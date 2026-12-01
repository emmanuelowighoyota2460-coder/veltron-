<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Env;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\AuditService;
use App\Services\CatalogService;
use App\Services\SettingsService;
use App\Services\TudowebsClient;

final class AdminApiController extends Controller
{
    public function __construct(
        Request $request,
        private readonly CatalogService $catalog,
        private readonly TudowebsClient $client,
        private readonly SettingsService $settings
    ) {
        parent::__construct($request);
    }

    public function index(): Response
    {
        $this->authorize('api.manage');
        // Config also carries database-stored secrets, so ask the environment directly.
        $envKey = trim((string) Env::get('TUDOWEBS_API_KEY', '')) !== '';
        $dbKey = Database::scalar("SELECT COUNT(*) FROM system_settings WHERE setting_key = 'tudowebs_api_key' AND is_secret = 1 AND setting_value IS NOT NULL") > 0;

        return $this->view('admin/api', [
            'pageTitle' => 'API management',
            'summary' => $this->catalog->summary(),
            'services' => $this->catalog->allServices(),
            'syncs' => Database::all('SELECT * FROM api_syncs ORDER BY id DESC LIMIT 8'),
            'logs' => Database::all('SELECT * FROM api_logs ORDER BY id DESC LIMIT 20'),
            'errorCount' => (int) Database::scalar(
                'SELECT COUNT(*) FROM api_logs WHERE status_code >= 400 AND created_at >= :since',
                ['since' => date('Y-m-d H:i:s', time() - 86400)]
            ),
            'keySource' => $envKey ? 'Environment variable' : ($dbKey ? 'Encrypted database setting' : 'Not configured'),
            'envOverride' => $envKey,
            'webhookSecretConfigured' => (string) Config::get('services.tudowebs.webhook_secret', '') !== '',
            'baseUrl' => $this->client->baseUrl(),
        ], 'admin');
    }

    public function saveKey(): Response
    {
        $this->authorize('api.manage');
        $admin = $this->requireUser();
        $key = trim((string) $this->request->input('api_key', ''));

        if (strlen($key) < 20 || !preg_match('/^[A-Za-z0-9_\-\.]+$/', $key)) {
            Session::flash('danger', 'That API key does not look valid. Paste the key exactly as issued.');
            return $this->redirect('/admin/api');
        }
        if (trim((string) Env::get('TUDOWEBS_API_KEY', '')) !== '') {
            Session::flash('warning', 'TUDOWEBS_API_KEY is set in the environment and takes precedence. Remove it from the environment to manage the key here.');
            return $this->redirect('/admin/api');
        }

        $this->settings->put('tudowebs_api_key', $key, 'api', true);
        AuditService::log((int) $admin['id'], 'admin.api_key_saved', 'system_settings', null, ['source' => 'database']);
        Session::flash('success', 'API key stored encrypted. Run a test or synchronise the catalogue.');
        return $this->redirect('/admin/api');
    }

    public function clearKey(): Response
    {
        $this->authorize('api.manage');
        $admin = $this->requireUser();
        $this->settings->put('tudowebs_api_key', null, 'api', true);
        AuditService::log((int) $admin['id'], 'admin.api_key_cleared', 'system_settings');
        Session::flash('success', 'Stored API key removed.');
        return $this->redirect('/admin/api');
    }

    public function test(): Response
    {
        $this->authorize('api.manage');
        $response = $this->client->get('/v1/plan');
        if ($response->ok()) {
            $planName = (string) ($response->data['plan']['name'] ?? 'Active plan');
            $planVersion = (string) ($response->data['version'] ?? '');
            Session::flash('success', 'Connection successful — plan: ' . $planName . ($planVersion !== '' ? ' (version ' . $planVersion . ')' : '') . '.');
        } else {
            Session::flash('danger', 'Connection failed (' . $response->status . '): ' . $response->message());
        }
        return $this->redirect('/admin/api');
    }

    public function sync(): Response
    {
        $this->authorize('api.manage');
        $admin = $this->requireUser();
        $result = $this->catalog->sync();
        AuditService::log((int) $admin['id'], 'admin.catalog_sync', 'service', null, ['ok' => $result['ok'], 'services' => $result['services']]);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['ok']
            ? 'Catalogue synchronised: ' . $result['services'] . ' service(s).'
            : 'Synchronisation failed: ' . $result['message']);
        return $this->redirect('/admin/api');
    }

    public function logs(): Response
    {
        $this->authorize('api.manage');
        $page = max(1, $this->request->int('page', 1));
        $perPage = 40;
        $total = (int) Database::scalar('SELECT COUNT(*) FROM api_logs');
        $logs = Database::all('SELECT * FROM api_logs ORDER BY id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage));

        return $this->view('admin/api-logs', [
            'pageTitle' => 'API logs',
            'logs' => $logs,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $perPage)),
            'total' => $total,
        ], 'admin');
    }
}
