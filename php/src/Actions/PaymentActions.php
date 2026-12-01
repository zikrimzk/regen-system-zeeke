<?php
declare(strict_types=1);
namespace ReGen\Actions;

use ReGen\{ConcurrentUpdate, HitPay, Http, PaymentOrders, RateLimiter, SchemaReadiness, Session};

trait PaymentActions
{
    private function paymentRoutes(string $path, string $method): void
    {
        if ($path === '/api/store/payments/cancel' && $method === 'POST') {
            $userId = Session::userId();
            RateLimiter::enforce('hitpay-cancel', (string)$userId, 8, 60);
            $reference = Http::jsonBody()['reference'] ?? null;
            if (!PaymentOrders::validReference($reference)) {
                Http::json(['success'=>false,'code'=>'PAYMENT_NOT_FOUND'],422);
            }
            if (!HitPay::available() || !(new SchemaReadiness($this->db))->paymentCancellationReady()) {
                Http::json(['success'=>false,'code'=>'PAYMENT_CANCEL_UNAVAILABLE'],503);
            }
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            try {
                $gateway = new HitPay();
                if (!(new PaymentOrders($this->db))->cancel($userId, $reference, HitPay::mode(), $gateway->cancel(...))) {
                    Http::json(['success'=>false,'code'=>'PAYMENT_NOT_FOUND'],404);
                }
                Http::json(['success'=>true]);
            } catch (ConcurrentUpdate) {
                Http::json(['success'=>false,'code'=>'PAYMENT_CANCEL_CONFLICT'],409);
            } catch (\ReGen\HitPayCheckoutException $error) {
                error_log('[HitPay cancellation] '.$reference.' reason='.$error->reason.' http_status='.(int)$error->httpStatus);
                Http::json(['success'=>false,'code'=>'PAYMENT_CANCEL_UNCONFIRMED'],502);
            }
        }
        // A6: check a promotion code for one package before checkout. Rate limited against code guessing.
        if ($path === '/api/store/promotions/quote' && $method === 'POST') {
            $userId = Session::userId();
            RateLimiter::enforce('promotion-quote',(string)$userId,20,600);
            $input = Http::jsonBody();
            try {
                $code = \ReGen\Promotions::code($input['code'] ?? null);
                if ($code === null) throw new \DomainException('Enter a code.');
                $find = $this->db->prepare('SELECT * FROM token_packages WHERE id=? AND active=1');
                $find->execute([is_int($input['packageId'] ?? null) ? $input['packageId'] : 0]);
                $package = $find->fetch();
                if (!$package) Http::json(['success'=>false,'message'=>'This package is no longer available.'],404);
                $quote = (new \ReGen\Promotions($this->db))->quote($userId,$package,$code);
                Http::json(['success'=>true,'offer'=>\ReGen\Promotions::offer($quote),'version'=>(int)$package['version']]);
            } catch (\DomainException $error) {
                Http::json(['success'=>false,'message'=>$error->getMessage()],422);
            }
        }
        if ($path === '/api/store/checkout' && $method === 'POST') {
            if (!HitPay::available()) Http::json(['success'=>false,'message'=>'Checkout is currently unavailable.'],503);
            $userId = Session::userId();
            RateLimiter::enforce('hitpay-checkout',(string)$userId,8,60);
            if (!(new SchemaReadiness($this->db))->payments()['schemaReady']) {
                Http::json(['success'=>false,'message'=>'Checkout is currently unavailable.'],503);
            }
            $input = Http::jsonBody();
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            try {
                $gateway = new HitPay();
                $order = (new PaymentOrders($this->db))->start($userId,$input,HitPay::mode(),$gateway->create(...));
                Http::json(['success'=>true,'order'=>$order],201);
            } catch (ConcurrentUpdate $error) {
                Http::json(['success'=>false,'message'=>$error->getMessage()],409);
            } catch (\DomainException $error) {
                Http::json(['success'=>false,'message'=>$error->getMessage()],422);
            }
        }
        if ($method !== 'GET' || !in_array($path, [
            '/api/store/payments','/api/admin/store/payments','/api/admin/store/payment-analytics',
        ], true)) return;
        $orders = new PaymentOrders($this->db);
        if ($path === '/api/admin/store/payment-analytics') {
            $readiness = (new SchemaReadiness($this->db))->payments();
            $days = in_array($_GET['days'] ?? '', ['7','30','90'], true) ? (int) $_GET['days'] : 30;
            $mode = in_array($_GET['mode'] ?? '', HitPay::MODES, true)
                ? $_GET['mode'] : (HitPay::mode() === 'sandbox' ? 'sandbox' : 'live');
            if (!$readiness['schemaReady']) Http::json(['success'=>false,'message'=>'Apply payment migration 026 before opening package sales.'],503);
            Http::json(['success'=>true,'mode'=>$mode,'checkout'=>$readiness,...$orders->analytics($days,$mode)]);
        }
        $reference = $_GET['order'] ?? null;
        if ($reference !== null && !PaymentOrders::validReference($reference)) {
            Http::json(['success'=>false,'message'=>'Enter a valid payment reference.'],422);
        }
        $userId = $path === '/api/store/payments' ? Session::userId() : null;
        if ($userId !== null && ($_GET['view'] ?? '') === 'result') {
            Http::json(['success'=>true,'selected'=>$reference === null ? null : $orders->selected($userId,$reference)]);
        }
        $options = [
            'query'=>is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']),0,80) : '',
            'status'=>in_array($_GET['status'] ?? '', [
                'creating','pending','failed','unavailable','paid','refunded','partially_refunded','link_expired','cancelled',
            ], true) ? $_GET['status'] : '',
            'days'=>in_array($_GET['days'] ?? '', ['7','30','90'], true) ? (int) $_GET['days'] : 0,
            'mode'=>in_array($_GET['mode'] ?? '', HitPay::MODES, true) ? $_GET['mode'] : '',
        ];
        $page = is_string($_GET['page'] ?? null) ? (int) $_GET['page'] : 1;
        Http::json(['success'=>true,...$orders->history($userId,$page,$reference,$options)]);
    }
}
