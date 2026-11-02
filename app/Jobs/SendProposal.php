<?php
namespace App\Jobs;
use App\Models\Delivery;
use App\Services\ProposalWorkflow;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendProposal implements ShouldQueue
{
    use Queueable;
    public $tries = 3;
    public function __construct(public int $deliveryId) {}
    public function backoff(): array { return [10, 60, 300]; }
    public function handle(ProposalWorkflow $workflow): void
    {
        $delivery = Delivery::with('recipient', 'proposal.publishedVersion')->find($this->deliveryId);
        // A deleted proposal also removes its queued deliveries.
        if (!$delivery) return;
        if (!in_array($delivery->status, ['queued', 'failed'])) return;
        if ($delivery->recipient->revoked_at || $delivery->proposal->archived_at || $delivery->proposal->isExpired() || $delivery->proposal->status !== 'open') {
            $delivery->update(['status' => 'cancelled', 'error' => 'Der Angebotslink ist nicht mehr zum Versand freigegeben.']);
            return;
        }
        if (!Delivery::whereKey($delivery->id)->whereIn('status', ['queued', 'failed'])->update(['status' => 'sending'])) return;
        try {
            $snapshot = $delivery->proposal->publishedVersion->snapshot;
            $variables = ['{{kontakt}}' => $delivery->recipient->name, '{{kunde}}' => $snapshot['customer']['company'], '{{angebot}}' => $snapshot['title'], '{{absender}}' => $snapshot['brand']['sender_name']];
            $body = strtr($delivery->message, $variables);
            $subject = strtr($delivery->subject, $variables);
            Mail::send('mail.proposal', ['body' => $body, 'link' => $delivery->recipient->link(), 'snapshot' => $snapshot], function ($message) use ($delivery, $subject, $snapshot) {
                $message->to($delivery->recipient->email, $delivery->recipient->name)->subject($subject);
                if ($snapshot['brand']['sender_email']) $message->replyTo($snapshot['brand']['sender_email'], $snapshot['brand']['sender_name']);
            });
            $status = in_array(config('mail.default'), ['log', 'array']) ? 'logged' : 'sent';
            $delivery->update(['status' => $status, 'sent_at' => now(), 'error' => null]);
            $workflow->event($delivery->proposal, $status, ['delivery_id' => $delivery->id], $delivery->recipient);
        } catch (Throwable $e) {
            $delivery->update(['status' => 'failed', 'error' => 'Der E-Mail-Transport ist fehlgeschlagen. Bitte prüfen Sie die SMTP-Einstellungen und versuchen Sie es erneut.']);
            $workflow->event($delivery->proposal, 'failed', ['delivery_id' => $delivery->id], $delivery->recipient);
            throw $e;
        }
    }
}
