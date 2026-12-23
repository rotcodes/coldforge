<?php

namespace Tests\Feature;

use App\Models\MailboxSetting;
use App\Models\MailMessage;
use App\Services\Mailbox\HostingerMailer;
use App\Services\Mailbox\MailboxClientFactory;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class MailSenderNameTest extends TestCase
{
    public function test_message_sender_names_are_preserved_in_the_email_header(): void
    {
        foreach (['Digitelly', 'Sameer'] as $name) {
            $mailbox = new MailboxSetting(['email' => 'sameer@digitelly.net', 'display_name' => 'Mailbox default']);
            $message = new MailMessage(['message_id' => 'sender-test@digitelly.net', 'from_name' => $name]);
            $message->setRelation('recipients', new Collection);
            $message->setRelation('attachments', new Collection);

            $email = (new ReflectionMethod(HostingerMailer::class, 'build'))
                ->invoke(new HostingerMailer(new MailboxClientFactory), $message, $mailbox);

            $this->assertSame($name, $email->getFrom()[0]->getName());
            $this->assertSame('sameer@digitelly.net', $email->getFrom()[0]->getAddress());
        }
    }

    public function test_messages_without_a_sender_name_use_the_mailbox_default(): void
    {
        foreach ([null, '', '   '] as $name) {
            $mailbox = new MailboxSetting(['email' => 'sameer@digitelly.net', 'display_name' => 'Sameer']);
            $message = new MailMessage(['message_id' => 'sender-test@digitelly.net', 'from_name' => $name]);
            $message->setRelation('recipients', new Collection);
            $message->setRelation('attachments', new Collection);

            $email = (new ReflectionMethod(HostingerMailer::class, 'build'))
                ->invoke(new HostingerMailer(new MailboxClientFactory), $message, $mailbox);

            $this->assertSame('Sameer', $email->getFrom()[0]->getName());
        }
    }
}
