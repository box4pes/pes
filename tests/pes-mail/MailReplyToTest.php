<?php

namespace Pes\Mail\Tests;

use Pes\Mail\Assembly;
use Pes\Mail\Assembly\Content;
use Pes\Mail\Assembly\Host;
use Pes\Mail\Assembly\Party;
use Pes\Mail\Mail;
use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\TestCase;

/**
 * Reply-To z Party musí dojít do PHPMaileru a nesmí přežít další odeslání na téže instanci.
 */
class MailReplyToTest extends TestCase {

    public function testReplyToIsPassedToPhpMailer(): void {
        $phpMailer = new CapturingPhpMailer(true);
        $mail = $this->createMail($phpMailer);

        $party = $this->baseParty()
            ->addCc('cc@example.test', 'Cc User')
            ->addBcc('bcc@example.test', 'Bcc User')
            ->addReplyTo('reply@example.test', 'Reply User');

        $this->assertTrue($mail->mail($this->assemblyWith($party)));

        $this->assertCount(1, $phpMailer->sends);
        $sent = $phpMailer->sends[0];
        $this->assertSame(
            ['reply@example.test' => ['reply@example.test', 'Reply User']],
            $sent['replyTo']
        );
        $this->assertSame([['to@example.test', 'To User']], $sent['to']);
        $this->assertSame([['cc@example.test', 'Cc User']], $sent['cc']);
        $this->assertSame([['bcc@example.test', 'Bcc User']], $sent['bcc']);
    }

    public function testSecondSendOnSameMailDoesNotKeepPreviousReplyTo(): void {
        $phpMailer = new CapturingPhpMailer(true);
        $mail = $this->createMail($phpMailer);

        $first = $this->baseParty()->addReplyTo('first-reply@example.test', 'First Reply');
        $second = (new Party())
            ->setFrom('from@example.test', 'From User')
            ->addTo('other-to@example.test', 'Other To')
            ->addReplyTo('second-reply@example.test', 'Second Reply');

        $this->assertTrue($mail->mail($this->assemblyWith($first)));
        $this->assertTrue($mail->mail($this->assemblyWith($second)));

        $this->assertCount(2, $phpMailer->sends);
        $this->assertSame(
            ['first-reply@example.test' => ['first-reply@example.test', 'First Reply']],
            $phpMailer->sends[0]['replyTo']
        );
        $this->assertSame(
            ['second-reply@example.test' => ['second-reply@example.test', 'Second Reply']],
            $phpMailer->sends[1]['replyTo']
        );
        $this->assertArrayNotHasKey('first-reply@example.test', $phpMailer->sends[1]['replyTo']);
        $this->assertSame([['other-to@example.test', 'Other To']], $phpMailer->sends[1]['to']);
    }

    public function testSendWithoutReplyToClearsReplyToFromPreviousSend(): void {
        $phpMailer = new CapturingPhpMailer(true);
        $mail = $this->createMail($phpMailer);

        $withReplyTo = $this->baseParty()->addReplyTo('leftover@example.test', 'Leftover');
        $withoutReplyTo = (new Party())
            ->setFrom('from@example.test', 'From User')
            ->addTo('next@example.test', 'Next To');

        $this->assertTrue($mail->mail($this->assemblyWith($withReplyTo)));
        $this->assertTrue($mail->mail($this->assemblyWith($withoutReplyTo)));

        $this->assertCount(2, $phpMailer->sends);
        $this->assertSame(
            ['leftover@example.test' => ['leftover@example.test', 'Leftover']],
            $phpMailer->sends[0]['replyTo']
        );
        $this->assertSame([], $phpMailer->sends[1]['replyTo']);
        $this->assertSame([['next@example.test', 'Next To']], $phpMailer->sends[1]['to']);
    }

    private function createMail(CapturingPhpMailer $phpMailer): Mail {
        $defaults = (new Assembly())->setHost((new Host())->setHost('localhost'));
        return new Mail($phpMailer, $defaults);
    }

    private function baseParty(): Party {
        return (new Party())
            ->setFrom('from@example.test', 'From User')
            ->addTo('to@example.test', 'To User');
    }

    private function assemblyWith(Party $party): Assembly {
        $content = (new Content())
            ->setSubject('Reply-To test')
            ->setHtml('<p>body</p>');
        return (new Assembly())
            ->setParty($party)
            ->setContent($content);
    }
}

class CapturingPhpMailer extends PHPMailer {

    /** @var list<array{replyTo: array, to: array, cc: array, bcc: array}> */
    public array $sends = [];

    public function send() {
        $this->sends[] = [
            'replyTo' => $this->getReplyToAddresses(),
            'to' => $this->getToAddresses(),
            'cc' => $this->getCcAddresses(),
            'bcc' => $this->getBccAddresses(),
        ];
        return true;
    }
}
