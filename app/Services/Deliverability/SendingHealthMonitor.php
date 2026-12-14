<?php

namespace App\Services\Deliverability;

use App\Models\ActivityLog;
use App\Models\MailboxSetting;
use App\Models\MailMessage;

class SendingHealthMonitor
{
    public function evaluate(): bool
    {
        // Outgoing messages become `synced` after mailbox synchronization. Keep
        // those accepted deliveries in the health sample; otherwise old
        // uncertain records eventually dominate and trigger a false pause.
        $recent = MailMessage::whereIn('source_type', ['campaign', 'sequence'])
            ->whereIn('status', ['sent', 'synced', 'failed', 'uncertain'])
            ->latest('id')
            ->limit(50)
            ->get();
        if ($recent->count() < 10) {
            return false;
        }
        $failures = $recent->whereIn('status', ['failed', 'uncertain'])->count();
        if (($failures * 5) < $recent->count()) {
            return false;
        }

        $mailbox = MailboxSetting::current();
        if (! $mailbox->automation_paused) {
            $mailbox->update(['automation_paused' => true, 'last_connection_error' => "Automation paused after {$failures} failures or uncertain results in the latest {$recent->count()} automated messages."]);
            ActivityLog::create(['action' => 'automation:auto_paused', 'subject_type' => 'mailbox', 'subject_id' => $mailbox->id, 'metadata' => ['failures' => $failures, 'sample' => $recent->count()], 'created_at' => now()]);
        }

        return true;
    }
}
