<?php

namespace App\Services\Deliverability;

use App\Models\ActivityLog;
use App\Models\CampaignSend;
use App\Models\Contact;
use App\Models\MailMessage;
use App\Models\SequenceEnrollment;
use App\Models\Suppression;
use Illuminate\Support\Facades\DB;

class InboundSignalProcessor
{
    public function process(int $limit = 100): int
    {
        $processed = 0;
        MailMessage::where('direction', 'incoming')->whereNull('delivery_processed_at')->oldest('id')->limit($limit)->get()
            ->each(function (MailMessage $message) use (&$processed) {
                $signal = $this->detect($message);
                if ($signal) {
                    DB::transaction(fn () => $this->apply($message, $signal));
                    $processed++;
                } else {
                    $message->update(['delivery_processed_at' => now()]);
                }
            });

        return $processed;
    }

    private function detect(MailMessage $message): ?array
    {
        $body = (string) ($message->plain_body ?: MailMessage::htmlToPlainText($message->html_body));
        $subject = strtolower((string) $message->subject);
        $from = strtolower((string) $message->from_email);
        if (preg_match('/report\s*domain\s*:|dmarc\s+(?:aggregate\s+)?report/i', $subject)) {
            return null;
        }
        $isDsn = str_contains($from, 'mailer-daemon') || str_contains($from, 'postmaster') || preg_match('/delivery (status|failure)|undeliver|returned mail|failure notice/i', $subject);
        if ($isDsn) {
            preg_match('/Status:\s*([245]\.\d+\.\d+)/i', $body, $status);
            if (empty($status[1])) {
                preg_match('/(?<![\d.])([45]\.\d{1,3}\.\d{1,3})(?!\d|\.\d)/', $body, $status);
            }
            preg_match('/Diagnostic-Code:\s*[^;]*;?\s*(.+)/i', $body, $diagnostic);
            $code = $status[1] ?? null;
            if (str_starts_with((string) $code, '2.')) {
                return null;
            }
            $permanent = $code !== null
                ? str_starts_with($code, '5.')
                : (bool) preg_match('/user unknown|mailbox.+(?:not found|does not exist)|invalid recipient|no such user|permanent failure|address (?:couldn.t be|not) found|account.+does not exist|wasn.t found at|host or domain name not found/i', $body);
            $event = $permanent ? 'hard_bounce' : 'soft_bounce';

            return ['event' => $event, 'recipient' => $this->recipient($body) ?? '', 'status' => $code, 'diagnostic' => mb_substr(trim($diagnostic[1] ?? ($body ?: $subject)), 0, 1000)];
        }

        $contact = $message->contact ?? Contact::where('email', $from)->first();
        $reply = preg_split('/^\s*(?:On .+wrote:|[-_]{2,}\s*(?:On\b|Original Message\b|$)|>)/mi', $body, 2)[0];
        if ($contact && mb_strlen(trim($reply)) <= 1000 && preg_match('/\b(unsubscribe|remove me|remove my (?:details|email|address|information)|stop emailing|do not email|don\'t email|opt[ -]?out)\b/i', $reply)) {
            return ['event' => 'unsubscribe_reply', 'recipient' => strtolower($contact->email), 'diagnostic' => 'Explicit opt-out request detected in an inbound reply.'];
        }

        return null;
    }

    private function recipient(string $body): ?string
    {
        $patterns = [
            '/(?:Final-Recipient|Original-Recipient):\s*(?:(?:rfc822|utf-8)\s*;)?\s*<?([^\s<>;]+)/i',
            '/^X-Failed-Recipients:\s*<?([^\s<>,;]+)/mi',
            '/<([^\s<>]+@[^\s<>]+)>\s*(?::|\.\.\.\s*Deferred:)/i',
            '/(?:wasn.t delivered to|was not delivered to|your message to(?: the Microsoft 365 group)?)\s+<?([^\s<>]+@[^\s<>]+)/iu',
            '/(?:email|message) couldn.t be forwarded from\s+<?([^\s<>]+@[^\s<>]+)/iu',
            '/(?:Delivery has failed to these recipients or groups|following recipients? (?:has|have) finally failed):[\s\S]{0,350}?([A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,})/i',
            '/addressed to\s+<?([^\s<>]+@[^\s<>]+)/i',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $body, $match)) {
                $email = strtolower(trim($match[1], " \t\r\n.,;<>"));
                if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    return $email;
                }
            }
        }

        return null;
    }

    private function apply(MailMessage $message, array $signal): void
    {
        $recipient = $signal['recipient'] ?: null;
        $outgoingQuery = $recipient ? MailMessage::where('direction', 'outgoing')
            ->whereIn('status', ['sent', 'synced'])
            ->whereHas('recipients', fn ($query) => $query->where('email', $recipient)) : null;
        $references = array_values(array_filter(array_map(fn ($id) => trim((string) $id, ' <>'), [$message->in_reply_to, ...($message->references ?? [])])));
        $outgoing = $references && $outgoingQuery ? (clone $outgoingQuery)->whereIn('message_id', $references)->latest('sent_at')->first() : null;
        $outgoing ??= $outgoingQuery?->latest('sent_at')->first();
        $contact = $recipient ? Contact::where('email', $recipient)->first() : null;
        $contact ??= $outgoing?->contact;
        $send = $outgoing?->campaign_send_id ? CampaignSend::with('campaign')->find($outgoing->campaign_send_id) : null;

        if (in_array($signal['event'], ['hard_bounce', 'unsubscribe_reply'], true) && $contact) {
            $reason = $signal['event'] === 'hard_bounce' ? 'hard_bounce' : 'unsubscribe_reply';
            $contact->update([
                'status' => $contact->status === 'complained' || ($signal['event'] === 'hard_bounce' && $contact->status === 'unsubscribed')
                    ? $contact->status : ($signal['event'] === 'hard_bounce' ? 'bounced' : 'unsubscribed'),
                'permission_status' => 'suppressed',
            ]);
            $suppression = Suppression::firstOrNew(['email' => strtolower($contact->email)]);
            if (! $suppression->exists || ($signal['event'] === 'unsubscribe_reply' && $contact->status !== 'complained')) {
                $suppression->fill([
                    'reason' => $reason, 'source' => 'inbound_mail', 'evidence' => $signal['diagnostic'], 'suppressed_at' => now(),
                ])->save();
            }
            SequenceEnrollment::where('contact_id', $contact->id)->whereIn('status', ['active', 'paused'])->update([
                'status' => 'stopped', 'stop_reason' => $reason, 'stopped_at' => now(), 'next_send_at' => null,
            ]);
        }

        if ($send) {
            if ($signal['event'] === 'hard_bounce' && $send->status !== 'bounced') {
                $send->update(['status' => 'bounced', 'failed_at' => now(), 'error' => $signal['diagnostic']]);
                $send->campaign()->increment('bounced_count');
            }
            $send->log($signal['event'], array_filter(['mail_message_id' => $message->id, 'status' => $signal['status'] ?? null, 'diagnostic' => $signal['diagnostic']]));
        }

        $message->update(['delivery_event' => $signal['event'], 'delivery_details' => $signal, 'delivery_processed_at' => now()]);
        ActivityLog::create(['action' => 'mail:'.$signal['event'], 'subject_type' => 'mail_message', 'subject_id' => $message->id, 'metadata' => ['recipient' => $recipient], 'created_at' => now()]);
    }
}
