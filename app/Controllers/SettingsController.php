<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Services\Aria2Exception;
use App\Services\NotificationService;
use App\Services\SettingsService;
use App\Services\TelegramService;
use InvalidArgumentException;

final class SettingsController extends Controller
{
    public function index(): void
    {
        $this->requireAuth();
        $tg = (new NotificationService())->config();
        $tg['token_mask'] = TelegramService::mask($tg['token']);
        unset($tg['token']); // el token nunca se manda al navegador

        $this->view('settings/index', [
            'title'    => 'Ajustes',
            'settings' => (new SettingsService())->all(),
            'telegram' => $tg,
            'events'   => NotificationService::EVENT_TYPES,
        ]);
    }

    public function save(): void
    {
        $this->requireAuth();
        $this->requirePost();
        try {
            (new SettingsService())->save(
                (int) ($_POST['global_download_limit'] ?? 0),
                (int) ($_POST['max_concurrent_downloads'] ?? 3),
                (float) ($_POST['bt_seed_ratio'] ?? 0),
            );
            $this->flash('success', 'Ajustes guardados y aplicados a aria2.');
        } catch (InvalidArgumentException $e) {
            $this->flash('danger', $e->getMessage());
        } catch (Aria2Exception $e) {
            $this->flash('warning', 'Ajustes guardados, pero aria2 no respondió: se aplicarán cuando arranque.');
        }
        $this->redirect('settings/index');
    }

    /** POST form: configuración de Telegram. */
    public function telegram(): void
    {
        $this->requireAuth();
        $this->requirePost();
        try {
            (new NotificationService())->save(
                !empty($_POST['tg_enabled']),
                (string) ($_POST['tg_token'] ?? ''),
                (string) ($_POST['tg_chat_id'] ?? ''),
                array_map('strval', (array) ($_POST['tg_events'] ?? [])),
            );
            $this->flash('success', 'Configuración de Telegram guardada.');
        } catch (InvalidArgumentException $e) {
            $this->flash('danger', $e->getMessage());
        }
        $this->redirect('settings/index');
    }

    /** POST JSON {token?, chats?}: manda un mensaje de prueba (usa lo escrito o lo guardado). */
    public function telegramTest(): void
    {
        $this->requireAuth();
        $this->requirePost();
        session_write_close();

        [$token, $chats] = $this->telegramInput();
        if (!TelegramService::validChats($chats)) {
            $this->json(['ok' => false, 'error' => 'Escribe o detecta al menos un chat'], 422);
            return;
        }
        $service = new NotificationService();
        $me = (new TelegramService($token))->me();
        if (!$me['ok']) {
            $this->json(['ok' => false, 'error' => $me['error']], 422);
            return;
        }
        $errors = $service->broadcast(
            "🔔 <b>Prueba de Sopa Downloader</b>\nLos avisos de descargas llegarán a este chat.",
            $token,
            $chats,
        );
        $this->json($errors
            ? ['ok' => false, 'error' => implode(' · ', $errors)]
            : ['ok' => true, 'bot' => '@' . ($me['result']['username'] ?? '')]);
    }

    /** POST JSON {token?}: chats donde está el bot (para elegir sin buscar IDs a mano). */
    public function telegramDetect(): void
    {
        $this->requireAuth();
        $this->requirePost();
        session_write_close();

        [$token] = $this->telegramInput();
        $tg = new TelegramService($token);
        $me = $tg->me();
        if (!$me['ok']) {
            $this->json(['ok' => false, 'error' => $me['error']], 422);
            return;
        }
        $r = $tg->detectChats();
        $this->json($r + ['bot' => '@' . ($me['result']['username'] ?? '')], $r['ok'] ? 200 : 422);
    }

    /** Token y chats del formulario; si vienen vacíos, los guardados. */
    private function telegramInput(): array
    {
        $in = $this->input();
        $saved = (new NotificationService())->config();
        $token = trim((string) ($in['token'] ?? '')) ?: $saved['token'];
        $chats = trim((string) ($in['chats'] ?? '')) ?: $saved['chats'];
        return [$token, $chats];
    }
}
