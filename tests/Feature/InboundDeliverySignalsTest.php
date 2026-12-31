<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignSend;
use App\Models\Contact;
use App\Models\MailboxSetting;
use App\Models\MailMessage;
use App\Models\Suppression;
use App\Models\Template;
use App\Services\Deliverability\InboundSignalProcessor;
use App\Services\EmailRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InboundDeliverySignalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_human_readable_provider_failures_link_to_synced_outgoing_messages(): void
    {
        $bodies = [
            "Your message wasn't delivered to missing@example.com because the address couldn't be found.\n550-5.1.1 The email account does not exist.",
            "This is the mail system.\n<missing@example.com>: host mail.example.com said: 550 5.4.1 Recipient address rejected: Access denied.",
            "Your message to missing@example.com couldn't be delivered.\nmissing wasn't found at example.com.",
            '<missing@example.com>: Host or domain name not found. Name service error.',
            "Your email couldn't be forwarded from missing@example.com to another email address.\nRemote server returned 552 5.2.0 Authentication required.",
        ];
        foreach ($bodies as $index => $body) {
            $contact = Contact::firstOrCreate(['email' => 'missing@example.com'], ['permission_status' => 'consented']);
            $template = Template::create(['name' => 'Example', 'subject' => 'Hello', 'from_email' => 'owner@example.org', 'html_body' => '<p>Hello</p>']);
            $campaign = Campaign::create(['name' => 'Example', 'template_id' => $template->id]);
            $send = CampaignSend::create(['campaign_id' => $campaign->id, 'contact_id' => $contact->id, 'status' => 'sent']);
            $outgoing = MailMessage::create(['direction' => 'outgoing', 'status' => 'synced', 'contact_id' => $contact->id, 'campaign_send_id' => $send->id, 'sent_at' => now()->addSeconds($index)]);
            $outgoing->recipients()->create(['type' => 'to', 'email' => $contact->email]);
            $inbound = MailMessage::create(['direction' => 'incoming', 'from_email' => 'mailer-daemon@example.org', 'subject' => 'Undelivered Mail Returned to Sender', 'plain_body' => $body]);

            $this->assertSame(1, app(InboundSignalProcessor::class)->process());
            $this->assertSame('missing@example.com', $inbound->fresh()->delivery_details['recipient']);
            $this->assertSame('bounced', $contact->fresh()->status);
            $this->assertSame('bounced', $send->fresh()->status);
            $this->assertSame(1, $campaign->fresh()->bounced_count);
            $this->assertDatabaseHas('suppressions', ['email' => 'missing@example.com']);
        }
    }

    public function test_delivery_report_references_select_the_actual_failed_send(): void
    {
        $contact = Contact::create(['email' => 'missing@example.com', 'permission_status' => 'consented']);
        $template = Template::create(['name' => 'Example', 'subject' => 'Hello', 'from_email' => 'owner@example.org', 'html_body' => '<p>Hello</p>']);
        $campaign = Campaign::create(['name' => 'Example', 'template_id' => $template->id]);
        $first = CampaignSend::create(['campaign_id' => $campaign->id, 'contact_id' => $contact->id, 'status' => 'sent']);
        $older = MailMessage::create(['direction' => 'outgoing', 'status' => 'synced', 'message_id' => 'older@example.org', 'contact_id' => $contact->id, 'campaign_send_id' => $first->id, 'sent_at' => now()->subDay()]);
        $older->recipients()->create(['type' => 'to', 'email' => $contact->email]);
        $newer = MailMessage::create(['direction' => 'outgoing', 'status' => 'sent', 'message_id' => 'newer@example.org', 'contact_id' => $contact->id, 'sent_at' => now()]);
        $newer->recipients()->create(['type' => 'to', 'email' => $contact->email]);
        MailMessage::create(['direction' => 'incoming', 'from_email' => 'postmaster@example.com', 'subject' => 'Undeliverable', 'in_reply_to' => 'older@example.org', 'plain_body' => "Final-Recipient: rfc822; missing@example.com\nStatus: 5.1.1"]);

        app(InboundSignalProcessor::class)->process();

        $this->assertSame('bounced', $first->fresh()->status);
    }

    public function test_dmarc_reports_are_not_bounces_and_temporary_failures_do_not_suppress(): void
    {
        $contact = Contact::create(['email' => 'busy@example.com', 'permission_status' => 'consented']);
        $report = MailMessage::create(['direction' => 'incoming', 'from_email' => 'postmaster@amazonses.com', 'subject' => 'Dmarc Aggregate Report Domain: {example.org}', 'plain_body' => 'This MIME email was sent through Amazon SES.']);
        $temporary = MailMessage::create(['direction' => 'incoming', 'from_email' => 'mailer-daemon@example.org', 'subject' => 'Undelivered Mail Returned to Sender', 'plain_body' => 'MAIL From:<owner@example.org> SIZE=5000. Host [5.79.25.26] said 452 4.3.1 Insufficient storage. <busy@example.com>... Deferred: 452 4.3.1 Insufficient storage. Previous diagnostic: no such user.']);
        $success = MailMessage::create(['direction' => 'incoming', 'from_email' => 'postmaster@example.org', 'subject' => 'Delivery Status Notification (Success)', 'plain_body' => "Final-Recipient: rfc822; busy@example.com\nStatus: 2.0.0"]);

        $this->assertSame(1, app(InboundSignalProcessor::class)->process());
        $this->assertNull($report->fresh()->delivery_event);
        $this->assertNotNull($report->fresh()->delivery_processed_at);
        $this->assertNull($success->fresh()->delivery_event);
        $this->assertSame('soft_bounce', $temporary->fresh()->delivery_event);
        $this->assertSame('consented', $contact->fresh()->permission_status);
        $this->assertDatabaseMissing('suppressions', ['email' => $contact->email]);
    }

    public function test_remove_my_details_is_honored_without_matching_quoted_unsubscribe_footers(): void
    {
        $optout = Contact::create(['email' => 'leave@example.com', 'status' => 'replied', 'permission_status' => 'legitimate_interest']);
        $reply = Contact::create(['email' => 'interested@example.com', 'permission_status' => 'consented']);
        MailMessage::create(['direction' => 'incoming', 'contact_id' => $optout->id, 'from_email' => $optout->email, 'subject' => 'Re: Hello', 'plain_body' => "Remove my details. Thanks\n\n ---- On Mon, 14 Dec owner@example.org wrote ----\n".str_repeat('Original content ', 100)]);
        MailMessage::create(['direction' => 'incoming', 'contact_id' => $reply->id, 'from_email' => $reply->email, 'subject' => 'Re: Hello', 'plain_body' => "Please send more information.\n\nOn Mon, 14 Dec owner@example.org wrote:\nDon't want these emails? Unsubscribe"]);

        $this->assertSame(1, app(InboundSignalProcessor::class)->process());
        $this->assertSame('unsubscribed', $optout->fresh()->status);
        $this->assertSame('suppressed', $optout->fresh()->permission_status);
        $this->assertSame('consented', $reply->fresh()->permission_status);
        $this->assertDatabaseMissing('suppressions', ['email' => $reply->email]);
    }

    public function test_bounce_does_not_erase_a_prior_unsubscribe(): void
    {
        $contact = Contact::create(['email' => 'leave@example.com', 'status' => 'unsubscribed', 'permission_status' => 'suppressed']);
        Suppression::create(['email' => $contact->email, 'reason' => 'unsubscribed', 'suppressed_at' => now()]);
        MailMessage::create(['direction' => 'incoming', 'from_email' => 'mailer-daemon@example.org', 'subject' => 'Undeliverable', 'plain_body' => "Final-Recipient: rfc822; leave@example.com\nStatus: 5.1.1"]);

        app(InboundSignalProcessor::class)->process();

        $this->assertSame('unsubscribed', $contact->fresh()->status);
        $this->assertSame('unsubscribed', Suppression::first()->reason);
    }

    public function test_both_template_alternatives_include_the_configured_mailing_address(): void
    {
        MailboxSetting::current()->update(['physical_address' => '1 Main Street']);
        $template = Template::create(['name' => 'Example', 'subject' => 'Hello', 'from_email' => 'owner@example.org', 'html_body' => '<p>Hello</p>', 'text_body' => 'Hello']);
        $contact = Contact::create(['email' => 'owner@example.com']);
        $campaign = Campaign::create(['name' => 'Example', 'template_id' => $template->id]);
        $send = CampaignSend::create(['campaign_id' => $campaign->id, 'contact_id' => $contact->id, 'status' => 'queued']);

        $mail = EmailRenderer::render($template, $contact, $send);

        $this->assertStringContainsString('1 Main Street', $mail['html']);
        $this->assertStringContainsString('1 Main Street', $mail['text']);
        $this->assertStringContainsString($mail['unsubscribe_url'], $mail['text']);
    }
}
