<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\AuditService;
use App\Services\SecretsService;
use App\Services\SettingsService;

/**
 * Admin → Secrets & credentials.
 *
 * Every credential the platform understands can be set here. Values are
 * encrypted with APP_KEY and only used when the matching environment
 * variable is empty (the environment always wins).
 */
final class AdminSecretsController extends Controller
{
    public function __construct(
        Request $request,
        private readonly SettingsService $settings
    ) {
        parent::__construct($request);
    }

    public function index(): Response
    {
        $this->authorize('settings.manage');

        return $this->view('admin/secrets', [
            'pageTitle' => 'Secrets & credentials',
            'groups' => SecretsService::grouped(),
            'appKeyConfigured' => strlen((string) Config::get('app.key', '')) >= 16,
        ], 'admin');
    }

    public function save(): Response
    {
        $this->authorize('settings.manage');
        $admin = $this->requireUser();

        $values = $this->request->input('secrets', []);
        $values = is_array($values) ? $values : [];
        $clears = $this->request->input('clear', []);
        $clears = is_array($clears) ? $clears : [];

        $saved = [];
        $cleared = [];
        $errors = [];

        foreach (array_unique(array_merge(array_keys($values), array_keys($clears))) as $key) {
            $key = (string) $key;
            if (!SecretsService::has($key)) {
                continue;
            }
            if (!empty($clears[$key])) {
                $result = SecretsService::clear($key, $this->settings);
                $result['ok'] ? $cleared[] = $key : $errors[] = $result['message'];
                continue;
            }
            $value = $values[$key] ?? '';
            if (!is_string($value) || trim($value) === '') {
                continue;
            }
            $result = SecretsService::save($key, $value, $this->settings);
            $result['ok'] ? $saved[] = $key : $errors[] = $result['message'];
        }

        if ($saved !== [] || $cleared !== []) {
            AuditService::log((int) $admin['id'], 'admin.secrets_updated', 'system_settings', null, [
                'saved' => $saved,
                'cleared' => $cleared,
            ]);
        }

        if ($errors !== []) {
            Session::flash('danger', implode(' ', array_unique($errors)));
        }
        if ($saved !== [] || $cleared !== []) {
            $parts = [];
            if ($saved !== []) {
                $parts[] = count($saved) . ' secret' . (count($saved) === 1 ? '' : 's') . ' saved';
            }
            if ($cleared !== []) {
                $parts[] = count($cleared) . ' removed';
            }
            Session::flash('success', ucfirst(implode(' and ', $parts)) . '. Changes take effect immediately.');
        }
        if ($saved === [] && $cleared === [] && $errors === []) {
            Session::flash('warning', 'No changes submitted.');
        }

        return $this->redirect('/admin/secrets');
    }
}
