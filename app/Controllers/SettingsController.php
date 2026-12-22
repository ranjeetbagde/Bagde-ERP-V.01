<?php
/**
 * Settings Controller
 */

declare(strict_types=1);

class SettingsController extends Controller
{
    /** Settings page */
    public function index(): void
    {
        $flat = [];
        foreach (Database::fetchAll('SELECT setting_key, setting_value FROM settings') as $row) {
            $flat[$row['setting_key']] = $row['setting_value'];
        }

        $this->view('settings/index', [
            'pageTitle' => 'Settings',
            'settings'  => $flat,
        ]);
    }

    /** About page — developer branding */
    public function about(): void
    {
        $this->view('settings/about', [
            'pageTitle' => 'About',
            'about'     => Branding::aboutInfo(),
        ]);
    }

    /** Update settings */
    public function update(): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'settings');
        }

        $allowedKeys = [
            'company_name', 'company_tagline', 'company_address', 'company_phone', 'company_email', 'company_gst',
            'financial_year', 'fy_start_month', 'default_trip_unit',
            'billing_policy', 'inventory_enabled', 'cash_in_hand', 'bank_balance',
            'cgst_rate', 'sgst_rate', 'igst_rate',
            'show_erp_footer_on_print',
        ];

        foreach ($allowedKeys as $key) {
            if (!array_key_exists($key, $_POST)) {
                continue;
            }
            $value = trim((string) $_POST[$key]);
            if ($key === 'billing_policy') {
                $value = 'invoice';
            }
            $exists = Database::fetchOne('SELECT id FROM settings WHERE setting_key = ?', [$key]);
            if ($exists) {
                Database::update('settings', [
                    'setting_value' => $value,
                    'updated_at'    => date('Y-m-d H:i:s'),
                ], 'setting_key = ?', [$key]);
            } else {
                Database::insert('settings', [
                    'setting_key'   => $key,
                    'setting_value' => $value,
                    'setting_group' => in_array($key, ['billing_policy', 'inventory_enabled', 'cash_in_hand', 'bank_balance', 'cgst_rate', 'sgst_rate', 'igst_rate'], true) ? 'accounting' : 'general',
                    'created_at'    => date('Y-m-d H:i:s'),
                ]);
            }
        }

        if (!empty($_FILES['company_logo']['name'])) {
            $logo = $this->uploadFile($_FILES['company_logo'], 'settings');
            if ($logo) {
                Database::update('settings', [
                    'setting_value' => $logo,
                    'updated_at'    => date('Y-m-d H:i:s'),
                ], 'setting_key = ?', ['company_logo']);
            }
        }

        ActivityLog::log(Auth::id(), 'update', 'Updated application settings', 'settings');
        $this->flashRedirect('success', 'Settings updated successfully.', 'settings');
    }

    /** Users list */
    public function users(): void
    {
        Auth::requireRole(['admin']);

        $users = Database::fetchAll(
            'SELECT id, name, email, role, mobile, is_active, last_login, created_at
             FROM users WHERE deleted_at IS NULL ORDER BY name'
        );

        $this->view('settings/users', [
            'pageTitle' => 'User Management',
            'users'     => $users,
        ]);
    }

    /** Store new user */
    public function storeUser(): void
    {
        Auth::requireRole(['admin']);

        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'settings/users');
        }

        $data = [
            'name'     => trim($_POST['name'] ?? ''),
            'email'    => trim($_POST['email'] ?? ''),
            'password' => $_POST['password'] ?? '',
            'role'     => $_POST['role'] ?? 'operator',
            'mobile'   => trim($_POST['mobile'] ?? ''),
        ];

        $validator = new Validator($data);
        $validator->required('name')->required('email')->email('email')->required('password')
            ->unique('email', 'users', 'email');

        if (!in_array($data['role'], ['admin', 'manager', 'accountant', 'operator', 'viewer'], true)) {
            $this->flashRedirect('error', 'Invalid role selected.', 'settings/users');
        }

        if (!$validator->passes()) {
            Session::flash('error', $validator->firstError());
            $this->redirect('settings/users');
        }

        if (strlen($data['password']) < 6) {
            $this->flashRedirect('error', 'Password must be at least 6 characters.', 'settings/users');
        }

        $id = Database::insert('users', [
            'name'       => $data['name'],
            'email'      => $data['email'],
            'password'   => password_hash($data['password'], PASSWORD_DEFAULT),
            'role'       => $data['role'],
            'mobile'     => $data['mobile'] ?: null,
            'is_active'  => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        ActivityLog::log(Auth::id(), 'create', 'Created user: ' . $data['email'], 'users', $id);
        $this->flashRedirect('success', 'User created successfully.', 'settings/users');
    }

    /** Update user */
    public function updateUser(string $id): void
    {
        Auth::requireRole(['admin']);

        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'settings/users');
        }

        $user = Database::fetchOne('SELECT * FROM users WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$user) {
            $this->flashRedirect('error', 'User not found.', 'settings/users');
        }

        $data = [
            'name'   => trim($_POST['name'] ?? ''),
            'email'  => trim($_POST['email'] ?? ''),
            'role'   => $_POST['role'] ?? $user['role'],
            'mobile' => trim($_POST['mobile'] ?? ''),
        ];

        $validator = new Validator($data);
        $validator->required('name')->required('email')->email('email')
            ->unique('email', 'users', 'email', (int) $id);

        if (!$validator->passes()) {
            Session::flash('error', $validator->firstError());
            $this->redirect('settings/users');
        }

        $updateData = [
            'name'       => $data['name'],
            'email'      => $data['email'],
            'role'       => $data['role'],
            'mobile'     => $data['mobile'] ?: null,
            'is_active'  => isset($_POST['is_active']) ? 1 : 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if (!empty($_POST['password'])) {
            if (strlen($_POST['password']) < 6) {
                $this->flashRedirect('error', 'Password must be at least 6 characters.', 'settings/users');
            }
            $updateData['password'] = password_hash($_POST['password'], PASSWORD_DEFAULT);
        }

        Database::update('users', $updateData, 'id = ?', [(int) $id]);
        ActivityLog::log(Auth::id(), 'update', 'Updated user: ' . $data['email'], 'users', (int) $id);
        $this->flashRedirect('success', 'User updated successfully.', 'settings/users');
    }

    /** Activity log page */
    public function activityLog(): void
    {
        $page = (int) ($this->query('page') ?: 1);
        $module = $this->query('module');
        $offset = ($page - 1) * ITEMS_PER_PAGE;

        $sql = 'SELECT al.*, u.name as user_name FROM activity_logs al
                LEFT JOIN users u ON u.id = al.user_id WHERE 1=1';
        $params = [];

        if ($module) {
            $sql .= ' AND al.module = ?';
            $params[] = $module;
        }

        $sql .= ' ORDER BY al.created_at DESC LIMIT ? OFFSET ?';
        $params[] = ITEMS_PER_PAGE;
        $params[] = $offset;

        $logs = Database::fetchAll($sql, $params);

        $countSql = 'SELECT COUNT(*) FROM activity_logs WHERE 1=1';
        $countParams = [];
        if ($module) {
            $countSql .= ' AND module = ?';
            $countParams[] = $module;
        }
        $total = (int) Database::fetchColumn($countSql, $countParams);

        $modules = Database::fetchAll('SELECT DISTINCT module FROM activity_logs WHERE module IS NOT NULL ORDER BY module');

        $this->view('settings/activity-log', [
            'pageTitle'  => 'Activity Log',
            'logs'       => $logs,
            'pagination' => [
                'total'       => $total,
                'page'        => $page,
                'per_page'    => ITEMS_PER_PAGE,
                'total_pages' => (int) ceil($total / ITEMS_PER_PAGE),
            ],
            'module'  => $module,
            'modules' => array_column($modules, 'module'),
        ]);
    }
}
