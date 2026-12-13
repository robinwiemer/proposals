<?php

namespace App\Services;

use App\Models\{Asset, Delivery, Proposal, Setting};
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use League\Flysystem\FilesystemException;
use Throwable;

class ProposalMailer
{
    public function __construct(private ProposalWorkflow $workflow) {}

    public function send(Delivery $delivery): Delivery
    {
        if (!Delivery::whereKey($delivery->id)->where('status', 'pending')->update(['status' => 'sending'])) {
            return $delivery->refresh();
        }

        $delivery->load('recipient', 'proposal.publishedVersion');
        $recipient = $delivery->recipient;
        $proposal = $delivery->proposal;
        $snapshot = $proposal?->publishedVersion?->snapshot;
        if (!$snapshot || !$recipient || $recipient->revoked_at || $proposal->archived_at || $proposal->isExpired() || $proposal->status !== 'open') {
            $delivery->update(['status' => 'cancelled', 'error' => 'Der persönliche Link ist nicht mehr zum Versand freigegeben.']);
            return $delivery;
        }

        $variables = ['{{kontakt}}' => $recipient->name, '{{kunde}}' => $snapshot['customer']['company'], '{{angebot}}' => $snapshot['title'], '{{absender}}' => $snapshot['brand']['sender_name']];
        $body = strtr(Setting::useDocumentTitleInMail($delivery->message), $variables);
        $subject = strtr($delivery->subject, $variables);
        $link = $recipient->link();
        $action = Proposal::snapshotIsContract($snapshot) ? 'Vertrag ansehen' : 'Angebot ansehen';
        try {
            $branding = Setting::current();
            $logo = $this->logo($branding['logo']);
            $views = ['html' => 'mail.proposal', 'raw' => "$body\n\n$action\n$link"];
            $data = ['body' => $body, 'link' => $link, 'action' => $action, 'branding' => $branding, 'logo' => $logo, 'number' => $snapshot['number']];
            $sent = Mail::send($views, $data, function ($message) use ($recipient, $subject, $snapshot) {
                $message->to($recipient->email, $recipient->name)->subject($subject);
                if ($snapshot['brand']['sender_email']) {
                    $message->replyTo($snapshot['brand']['sender_email'], $snapshot['brand']['sender_name']);
                }
            });
        } catch (Throwable) {
            $delivery->update(['status' => 'failed', 'error' => 'E-Mail konnte nicht versendet werden. Bitte prüfen Sie die Mail-Einstellungen.']);
            $this->workflow->event($proposal, 'failed', ['delivery_id' => $delivery->id], $recipient);
            return $delivery;
        }

        if (!$sent) {
            $delivery->update(['status' => 'cancelled', 'error' => 'Der Versand wurde abgebrochen.']);
            return $delivery;
        }

        $status = in_array(config('mail.default'), ['log', 'array'], true) ? 'logged' : 'sent';
        $delivery->update(['status' => $status, 'sent_at' => now(), 'error' => null]);
        $this->workflow->event($proposal, $status, ['delivery_id' => $delivery->id], $recipient);
        return $delivery;
    }

    private function logo(?string $assetId): ?array
    {
        $asset = $assetId ? Asset::find($assetId) : null;
        if (!$asset) {
            return null;
        }

        try {
            // Existing uploads can reference the private S3 disk by its older name.
            $storage = $asset->disk === 'private' && config('filesystems.disks.private') === null
                ? Storage::disk('s3') : $asset->storage();
            $contents = $storage->get($asset->path);
        } catch (FilesystemException|InvalidArgumentException) {
            return null;
        }

        $size = is_string($contents) ? @getimagesizefromstring($contents) : false;
        if (!$size || !in_array($size[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
            return null;
        }

        $scale = min(1, 180 / $size[0], 72 / $size[1]);
        return [
            'contents' => $contents,
            'name' => 'firmenlogo.' . image_type_to_extension($size[2], false),
            'mime' => $size['mime'],
            'width' => max(1, (int) round($size[0] * $scale)),
            'height' => max(1, (int) round($size[1] * $scale)),
        ];
    }
}
