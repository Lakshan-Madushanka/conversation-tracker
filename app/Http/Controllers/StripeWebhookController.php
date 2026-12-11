<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Billing\ApplyPendingPlan;
use App\Models\ProcessedWebhookEvent;
use App\Models\User;
use App\Notifications\PaymentFailed;
use Illuminate\Http\Request;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Http\Controllers\WebhookController as CashierWebhookController;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The single Stripe webhook endpoint.
 *
 * Cashier verifies Stripe's signature through its own middleware. This
 * controller adds the part the app owns: the event id is claimed before the
 * handler runs, so a replayed delivery finds the row and changes nothing. A
 * handler that throws releases the claim so Stripe's retry can try again.
 */
final class StripeWebhookController extends CashierWebhookController
{
    public function handleWebhook(Request $request): Response
    {
        $payload = json_decode($request->getContent(), true);
        $eventId = is_array($payload) ? ($payload['id'] ?? null) : null;
        $type = is_array($payload) ? ($payload['type'] ?? null) : null;

        if (! is_string($eventId) || $eventId === '') {
            return new Response('Missing event id', 400);
        }

        $claimed = ProcessedWebhookEvent::query()->insertOrIgnore([
            'stripe_event_id' => $eventId,
            'type' => is_string($type) ? $type : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]) > 0;

        if (! $claimed) {
            return new Response('Webhook already handled', 200);
        }

        try {
            $response = parent::handleWebhook($request);
        } catch (Throwable $exception) {
            ProcessedWebhookEvent::query()
                ->where('stripe_event_id', $eventId)
                ->delete();

            throw $exception;
        }

        ProcessedWebhookEvent::query()
            ->where('stripe_event_id', $eventId)
            ->update([
                'processed_at' => now(),
                'updated_at' => now(),
            ]);

        return $response;
    }

    /**
     * Checkout is where Stripe first knows the card. The subscription itself
     * arrives through customer.subscription.created, which Cashier already
     * stores, so this handler only acknowledges the successful session.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleCheckoutSessionCompleted(array $payload): Response
    {
        return $this->successMethod();
    }

    /**
     * A paid invoice is the moment a period's credits belong to the learner.
     * The credit ledger arrives with Phase 2; this handler is the single seam
     * it will plug into, so the webhook contract is already in place.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleInvoicePaid(array $payload): Response
    {
        return $this->successMethod();
    }

    /**
     * Before the renewal invoice is finalised, a scheduled downgrade is
     * applied. The swap is not prorated: the learner already paid for the
     * higher plan until the period ends.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleInvoiceUpcoming(array $payload): Response
    {
        $user = $this->billableFor($payload);

        if ($user instanceof User) {
            app(ApplyPendingPlan::class)->handle($user);
        }

        return $this->successMethod();
    }

    /**
     * A failed charge is followed by Stripe's own retries. The learner is told
     * plainly; access is not guessed locally.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleInvoicePaymentFailed(array $payload): Response
    {
        $user = $this->billableFor($payload);

        if ($user instanceof User) {
            $user->notify(new PaymentFailed(
                $payload['data']['object']['id'] ?? null,
            ));
        }

        return $this->successMethod();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function billableFor(array $payload): ?User
    {
        $customer = $payload['data']['object']['customer'] ?? null;

        if (! is_string($customer) || $customer === '') {
            return null;
        }

        $billable = Cashier::findBillable($customer);

        return $billable instanceof User ? $billable : null;
    }
}
