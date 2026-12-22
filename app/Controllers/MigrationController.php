<?php
/**
 * Database Migration Manager + System Health (admin only).
 */

declare(strict_types=1);

class MigrationController extends Controller
{
    public function index(): void
    {
        Auth::requireRole(['admin']);

        MigrationService::ensureTables();

        $this->view('settings/migrations', [
            'pageTitle'       => 'Database Migrations',
            'pending'         => MigrationService::getPendingList(),
            'applied'         => MigrationService::getAppliedList(),
            'logs'            => MigrationService::getLogs(80),
            'codeVersion'     => Branding::migrationVersion(),
            'appliedVersion'  => MigrationService::latestAppliedNumber(),
            'schemaGaps'      => SystemHealthService::criticalSchemaGaps(),
        ]);
    }

    public function apply(): void
    {
        Auth::requireRole(['admin']);

        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'settings/migrations');
        }

        $name = basename((string) ($_POST['migration_name'] ?? ''));
        if ($name === '') {
            $this->flashRedirect('error', 'Select a migration to apply.', 'settings/migrations');
        }

        $result = MigrationService::apply($name, Auth::id());

        $this->flashRedirect(
            $result['success'] ? 'success' : 'error',
            $result['message'],
            'settings/migrations'
        );
    }

    public function applyAll(): void
    {
        Auth::requireRole(['admin']);

        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'settings/migrations');
        }

        $result = MigrationService::applyAllPending(Auth::id());

        if ($result['failed'] !== []) {
            $fail = $result['failed'][0];
            $msg = count($result['applied']) > 0
                ? 'Applied ' . count($result['applied']) . ' migration(s). Failed on ' . $fail['file'] . ': ' . $fail['message']
                : 'Failed: ' . $fail['message'];
            $this->flashRedirect('error', $msg, 'settings/migrations');
        }

        $this->flashRedirect(
            'success',
            'All pending migrations applied (' . count($result['applied']) . ').',
            'settings/migrations'
        );
    }

    public function health(): void
    {
        Auth::requireRole(['admin']);

        $this->view('settings/health', [
            'pageTitle' => 'System Health',
            'health'    => SystemHealthService::report(),
        ]);
    }
}
