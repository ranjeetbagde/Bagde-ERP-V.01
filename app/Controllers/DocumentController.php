<?php
/**
 * Document Controller
 */

declare(strict_types=1);

class DocumentController extends Controller
{
    private const ENTITY_TYPES = ['customer', 'driver', 'labour', 'trip', 'expense', 'diesel'];

    private const DOCUMENT_TYPES = ['licence', 'aadhaar', 'invoice', 'receipt', 'contract', 'general', 'other'];

    /** List documents */
    public function index(): void
    {
        $entityType = $this->query('entity_type');
        $entityId = (int) ($this->query('entity_id') ?: 0);
        $documentType = trim($this->query('document_type') ?? $this->query('category') ?? '');
        $page = (int) ($this->query('page') ?: 1);
        $offset = ($page - 1) * ITEMS_PER_PAGE;

        $sql = 'SELECT d.*, u.name as uploaded_by_name FROM documents d
                LEFT JOIN users u ON u.id = d.uploaded_by WHERE 1=1';
        $params = [];

        if ($entityType) {
            $sql .= ' AND d.entity_type = ?';
            $params[] = $entityType;
        }
        if ($entityId) {
            $sql .= ' AND d.entity_id = ?';
            $params[] = $entityId;
        }
        if ($documentType !== '') {
            $sql .= ' AND d.document_type = ?';
            $params[] = $documentType;
        }

        $sql .= ' ORDER BY d.created_at DESC LIMIT ? OFFSET ?';
        $params[] = ITEMS_PER_PAGE;
        $params[] = $offset;

        $documents = Database::fetchAll($sql, $params);

        $countSql = 'SELECT COUNT(*) FROM documents d WHERE 1=1';
        $countParams = [];
        if ($entityType) {
            $countSql .= ' AND d.entity_type = ?';
            $countParams[] = $entityType;
        }
        if ($entityId) {
            $countSql .= ' AND d.entity_id = ?';
            $countParams[] = $entityId;
        }
        if ($documentType !== '') {
            $countSql .= ' AND d.document_type = ?';
            $countParams[] = $documentType;
        }
        $total = (int) Database::fetchColumn($countSql, $countParams);

        $this->view('documents/index', [
            'pageTitle'    => 'Documents',
            'documents'    => $documents,
            'pagination'   => [
                'total'       => $total,
                'page'        => $page,
                'per_page'    => ITEMS_PER_PAGE,
                'total_pages' => (int) ceil($total / ITEMS_PER_PAGE),
            ],
            'entityType'   => $entityType,
            'entityId'     => $entityId,
            'documentType' => $documentType,
            'entityTypes'  => self::ENTITY_TYPES,
            'documentTypes'=> self::DOCUMENT_TYPES,
        ]);
    }

    /** Upload form page */
    public function uploadForm(): void
    {
        $entityType = $this->query('entity_type');
        $entityId = (int) ($this->query('entity_id') ?: 0);

        $this->view('documents/upload', [
            'pageTitle'     => 'Upload Document',
            'entityType'    => $entityType,
            'entityId'      => $entityId,
            'entityTypes'   => self::ENTITY_TYPES,
            'documentTypes' => self::DOCUMENT_TYPES,
        ]);
    }

    /** Store uploaded document */
    public function upload(): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'documents/upload');
        }

        $entityType = $_POST['entity_type'] ?? '';
        $entityId = (int) ($_POST['entity_id'] ?? 0);
        $documentType = trim($_POST['document_type'] ?? $_POST['category'] ?? 'general');

        if (!in_array($entityType, self::ENTITY_TYPES, true) || !$entityId) {
            $this->flashRedirect('error', 'Entity type and ID are required.', 'documents/upload');
        }

        if (!$this->entityExists($entityType, $entityId)) {
            $this->flashRedirect('error', 'The selected record was not found.', 'documents/upload');
        }

        if (empty($_FILES['document']['name'])) {
            $this->flashRedirect('error', 'Please select a file to upload.', 'documents/upload');
        }

        $uploadError = $this->uploadErrorMessage((int) $_FILES['document']['error']);
        if ($uploadError !== null) {
            $this->flashRedirect('error', $uploadError, 'documents/upload');
        }

        $baseDir = $this->ensureUploadDirectory('documents');
        if ($baseDir === null) {
            $this->flashRedirect(
                'error',
                'Upload folder is missing or not writable. Contact administrator to fix public/uploads/documents/.',
                'documents/upload'
            );
        }

        $subdir = 'documents/' . $entityType;
        $filename = $this->uploadFile($_FILES['document'], $subdir);

        if (!$filename) {
            $this->flashRedirect(
                'error',
                'File upload failed. Allowed: PDF, JPG, PNG, DOC, DOCX. Max ' . round(MAX_UPLOAD_SIZE / 1048576, 1) . ' MB.',
                'documents/upload'
            );
        }

        $id = Database::insert('documents', [
            'entity_type'   => $entityType,
            'entity_id'     => $entityId,
            'document_type' => $documentType,
            'file_name'     => $filename,
            'original_name' => $_FILES['document']['name'],
            'file_size'     => (int) $_FILES['document']['size'],
            'uploaded_by'   => Auth::id(),
        ]);

        ActivityLog::log(Auth::id(), 'upload', "Uploaded document for $entityType #$entityId", 'documents', $id);
        $this->flashRedirect('success', 'Document uploaded successfully.', 'documents/' . $id);
    }

    /** View document details */
    public function show(string $id): void
    {
        $document = $this->findDocument((int) $id);
        if (!$document) {
            $this->flashRedirect('error', 'Document not found.', 'documents');
        }

        $this->view('documents/show', [
            'pageTitle' => 'Document',
            'document'  => $document,
        ]);
    }

    /** Delete document */
    public function delete(string $id): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'documents');
        }

        $document = $this->findDocument((int) $id);
        if (!$document) {
            $this->flashRedirect('error', 'Document not found.', 'documents');
        }

        $filePath = UPLOAD_PATH . '/' . ltrim((string) $document['file_name'], '/');
        if (is_file($filePath)) {
            unlink($filePath);
        }

        Database::query('DELETE FROM documents WHERE id = ?', [(int) $id]);
        ActivityLog::log(Auth::id(), 'delete', 'Deleted document ID: ' . $id, 'documents', (int) $id);
        $this->flashRedirect('success', 'Document deleted.', 'documents');
    }

    /** Secure authenticated file download */
    public function download(string $id): void
    {
        $document = $this->findDocument((int) $id);
        if (!$document) {
            $this->flashRedirect('error', 'Document not found.', 'documents');
        }

        $filePath = UPLOAD_PATH . '/' . ltrim((string) $document['file_name'], '/');
        if (!is_file($filePath)) {
            $this->flashRedirect('error', 'File not found on server.', 'documents/' . $id);
        }

        $mime = mime_content_type($filePath) ?: 'application/octet-stream';
        $downloadName = basename((string) ($document['original_name'] ?: $document['file_name']));

        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="' . $downloadName . '"');
        header('Content-Length: ' . (string) filesize($filePath));
        readfile($filePath);
        exit;
    }

    private function findDocument(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT d.*, u.name as uploaded_by_name
             FROM documents d
             LEFT JOIN users u ON u.id = d.uploaded_by
             WHERE d.id = ?',
            [$id]
        );
    }

    /** Ensure public/uploads/documents exists and is writable */
    private function ensureUploadDirectory(string $subdir): ?string
    {
        $dir = rtrim(UPLOAD_PATH, '/\\') . '/' . trim($subdir, '/');
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
                return null;
            }
        }
        if (!is_writable($dir)) {
            return null;
        }
        return $dir;
    }

    private function uploadErrorMessage(int $code): ?string
    {
        return match ($code) {
            UPLOAD_ERR_OK       => null,
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'File exceeds maximum upload size.',
            UPLOAD_ERR_PARTIAL  => 'File was only partially uploaded. Try again.',
            UPLOAD_ERR_NO_FILE  => 'No file was uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'Server temp folder missing. Contact administrator.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
            UPLOAD_ERR_EXTENSION  => 'Upload blocked by server extension.',
            default               => 'Upload failed. Please try again.',
        };
    }

    /** Verify linked entity exists before upload */
    private function entityExists(string $entityType, int $entityId): bool
    {
        $tables = [
            'customer' => 'customers',
            'driver'   => 'drivers',
            'labour'   => 'labours',
            'trip'     => 'trips',
            'expense'  => 'expenses',
            'diesel'   => 'diesel_purchases',
        ];

        $table = $tables[$entityType] ?? null;
        if (!$table) {
            return false;
        }

        $row = Database::fetchOne(
            "SELECT id FROM {$table} WHERE id = ? AND deleted_at IS NULL",
            [$entityId]
        );

        return $row !== null;
    }
}
