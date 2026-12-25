<?php

namespace App\Mail\Transports;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;

/**
 * Standard Symfony/Laravel HTTP mail transport for Brevo Transactional Email API v3.
 * Sends over HTTPS (Port 443) so it works reliably on hosts that block outbound SMTP ports.
 */
class BrevoTransport extends AbstractTransport
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $endpoint = 'https://api.brevo.com/v3/smtp/email',
        private readonly int $timeoutSeconds = 15,
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        if (trim($this->apiKey) === '') {
            throw new TransportException('Brevo API key is not configured. Set BREVO_API_KEY in your environment.');
        }

        $email = MessageConverter::toEmail($message->getOriginalMessage());

        $fromAddresses = $email->getFrom();
        if ($fromAddresses === []) {
            throw new TransportException('Brevo email requires a verified sender (From) address.');
        }

        $to = $this->formatAddresses($email->getTo());
        if ($to === []) {
            throw new TransportException('Brevo email requires at least one recipient (To) address.');
        }

        $payload = [
            'sender' => $this->formatAddress($fromAddresses[0]),
            'to' => $to,
            'subject' => (string) ($email->getSubject() ?? ''),
        ];

        $cc = $this->formatAddresses($email->getCc());
        if ($cc !== []) {
            $payload['cc'] = $cc;
        }

        $bcc = $this->formatAddresses($email->getBcc());
        if ($bcc !== []) {
            $payload['bcc'] = $bcc;
        }

        $replyTo = $email->getReplyTo();
        if ($replyTo !== []) {
            $payload['replyTo'] = $this->formatAddress($replyTo[0]);
        }

        $htmlBody = $email->getHtmlBody();
        if (is_string($htmlBody) && $htmlBody !== '') {
            $payload['htmlContent'] = $htmlBody;
        }

        $textBody = $email->getTextBody();
        if (is_string($textBody) && $textBody !== '') {
            $payload['textContent'] = $textBody;
        }

        if (! isset($payload['htmlContent']) && ! isset($payload['textContent'])) {
            $payload['textContent'] = '';
        }

        $attachments = [];
        foreach ($email->getAttachments() as $part) {
            $attachments[] = [
                'name' => $part->getFilename() ?: 'attachment',
                'content' => base64_encode($part->getBody()),
            ];
        }
        if ($attachments !== []) {
            $payload['attachment'] = $attachments;
        }

        $response = Http::acceptJson()
            ->asJson()
            ->timeout($this->timeoutSeconds)
            ->retry(2, 250, fn (\Throwable $e): bool => $e instanceof ConnectionException, throw: false)
            ->withHeaders(['api-key' => $this->apiKey])
            ->post($this->endpoint, $payload);

        if ($response->failed()) {
            $apiMessage = (string) ($response->json('message') ?? $response->body());
            throw new TransportException(
                sprintf('Brevo API request failed (%d): %s', $response->status(), trim($apiMessage))
            );
        }

        $messageId = $response->json('messageId');
        if (is_string($messageId) && $messageId !== '') {
            $message->getOriginalMessage()->getHeaders()->addTextHeader('X-Brevo-Message-Id', $messageId);
        }
    }

    /**
     * @param  array<int, Address>  $addresses
     * @return array<int, array{email: string, name?: string}>
     */
    private function formatAddresses(array $addresses): array
    {
        return array_values(array_map(
            fn (Address $addr): array => $this->formatAddress($addr),
            $addresses
        ));
    }

    /**
     * @return array{email: string, name?: string}
     */
    private function formatAddress(Address $address): array
    {
        $entry = ['email' => $address->getAddress()];
        $name = trim($address->getName());
        if ($name !== '') {
            $entry['name'] = $name;
        }

        return $entry;
    }

    public function __toString(): string
    {
        return 'brevo';
    }
}
