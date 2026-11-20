<?php

namespace App\Http\Controllers;

use App\Models\GiftCardOrder;
use App\Models\MarketplaceOrderPayment;
use App\Models\Order;
use App\Services\GiftCards\GiftCardPurchaseService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * La pagina del codice di una gift card gia' pagata.
 *
 * Il codice e' denaro: si vede solo dal compratore (o da chi puo' operare sul
 * suo conto), mai in una risposta cacheable, mai in un log. Le visite si
 * contano, cosi' un admin vede se il cliente ha davvero aperto il codice.
 */
class GiftCardVoucherController extends Controller
{
    public function show(Request $request, Order $order): Response|View
    {
        $user = $request->user();

        $gc = GiftCardOrder::query()
            ->with(['product', 'voucher'])
            ->where('order_id', $order->id)
            ->first();

        abort_unless($gc !== null, 404);

        // 403 e non 404: chi prova l'uuid di un ordine altrui deve leggere che
        // non e' suo, senza vedere nulla di quell'ordine.
        $account = $order->buyerAccount()->first();
        abort_unless(
            $account && ((int) $order->buyer_user_id === (int) $user->id || $user->canOperateOnAccount($account)),
            403
        );

        // In attesa della quota in euro: se il tempo e' scaduto (o il pagamento e'
        // arrivato senza che il cliente tornasse) lo si scopre adesso, senza
        // aspettare il cron.
        if ($gc->isAwaitingPayment()) {
            $gc = app(GiftCardPurchaseService::class)->chiudiSeScaduto($gc)->load(['product', 'voucher']);
        }

        $pagamento = $gc->isAwaitingPayment()
            ? MarketplaceOrderPayment::query()->where('order_id', $order->id)->first()
            : null;

        $voucher = $gc->voucher;

        if ($voucher && $gc->status === GiftCardOrder::STATUS_COMPLETED) {
            $voucher->forceFill([
                'view_count'      => $voucher->view_count + 1,
                'first_viewed_at' => $voucher->first_viewed_at ?? now(),
            ])->save();
        }

        $vista = view('portal.giftcard-voucher', [
            'pageTitle'      => 'La tua gift card — Shop KMoney',
            'currentAccount' => $account,
            'currentUser'    => $user,
            'order'          => $order,
            'gc'             => $gc,
            'voucher'        => $voucher,
            'pagamento' => $pagamento,
            'activeNav'      => 'ordini',
        ]);

        return response($vista)->withHeaders([
            'Cache-Control' => 'no-store, private',
            'Pragma'        => 'no-cache',
        ]);
    }
}
