<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;

/**
 * Campanella delle notifiche per il backoffice (02/12/2026).
 *
 * La campanella del layout era nascosta a tutto il backoffice perche'
 * /notifiche (PortalController) rimanda gli admin alla dashboard. Risultato:
 * le notifiche database inviate agli admin (KYC da verificare, richieste
 * agente, fidi...) esistevano ma non c'era nessun posto dove leggerle.
 * Questa e' la pagina gemella per l'admin: stessa vista del portale, con le
 * rotte di "letto" dell'admin.
 */
class AdminNotificationController extends Controller
{
    public function index(Request $request): View
    {
        $notifications = $request->user()
            ->notifications()
            ->latest()
            ->paginate(30);

        return view('portal.notifications', [
            'pageTitle'         => 'Notifiche',
            'notifications'     => $notifications,
            'activeNav'         => 'admin-notifications',
            'readRouteName'     => 'admin.notifications.read',
            'readAllRouteName'  => 'admin.notifications.read-all',
        ]);
    }

    public function markRead(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        $link = (string) ($notification->data['link'] ?? '');
        $host = parse_url($link, PHP_URL_HOST);

        // Solo link interni: path relativo o stesso host dell'app.
        if ($link === '' || ($host !== null && $host !== request()->getHost())) {
            return redirect()->route('admin.notifications.index');
        }

        return redirect($link);
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('portal_success', 'Tutte le notifiche segnate come lette.');
    }
}
