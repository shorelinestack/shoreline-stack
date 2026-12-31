<?php

namespace App\Mail;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use phpseclib3\Crypt\RSA;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Email;

final class GraphTransport extends AbstractTransport
{
    private string $token = '';

    private int $expires = 0;

    public function __construct(private readonly array $config)
    {
        parent::__construct();
    }

    public function __toString(): string
    {
        return 'graph';
    }

    private static function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function request(): PendingRequest
    {
        $request = Http::withoutRedirecting();
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            $request->withOptions(['curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]]);
        }

        return $request;
    }

    private function accessToken(): string
    {
        if ($this->expires > time()) {
            return $this->token;
        }
        $client = $this->config['client'];
        $tenant = $this->config['tenant'];
        if (! Str::isUuid($client) || ! Str::isUuid($tenant)) {
            throw new TransportException('Missing or invalid Graph tenant or client.');
        }
        $url = "https://login.microsoftonline.com/$tenant/oauth2/v2.0/token";
        $now = time();
        try {
            $certificate = file_get_contents($this->config['certificate']);
            $key = RSA::loadPrivateKey(file_get_contents($this->config['key']))
                ->withPadding(RSA::SIGNATURE_PSS)->withHash('sha256')->withMGFHash('sha256')->withSaltLength(32);
            $header = ['alg' => 'PS256', 'typ' => 'JWT', 'x5t#S256' => self::encode(hash('sha256', $certificate, true))];
            $claims = ['iss' => $client, 'sub' => $client, 'aud' => $url, 'jti' => (string) Str::uuid(), 'nbf' => $now - 30, 'exp' => $now + 300];
            $data = self::encode(json_encode($header)).'.'.self::encode(json_encode($claims));
            $response = $this->request()->timeout(12)->asForm()->post($url, [
                'client_id' => $client, 'grant_type' => 'client_credentials',
                'scope' => 'https://graph.microsoft.com/.default',
                'client_assertion_type' => 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer',
                'client_assertion' => $data.'.'.self::encode($key->sign($data)),
            ]);
        } catch (\Throwable) {
            throw new TransportException('Graph certificate or token connection failed.');
        }
        $token = $response->json('access_token');
        if (! $response->ok() || ! is_string($token) || $token === '') {
            throw new TransportException('Graph authentication failed. HTTP '.$response->status());
        }
        $this->expires = $now + (int) $response->json('expires_in') - 120;

        return $this->token = $token;
    }

    public function checkAuthentication(): void
    {
        $this->accessToken();
    }

    protected function doSend(SentMessage $message): void
    {
        $email = $message->getOriginalMessage();
        $sender = $this->config['sender'];
        if (! $email instanceof Email || count($email->getFrom()) !== 1 ||
            strcasecmp($email->getFrom()[0]->getAddress(), $sender) !== 0 ||
            strcasecmp($message->getEnvelope()->getSender()->getAddress(), $sender) !== 0) {
            throw new TransportException('Graph sender must match the configured mailbox.');
        }
        if ($email->getBcc()) {
            throw new TransportException('Graph MIME transport does not support Bcc.');
        }
        $url = 'https://graph.microsoft.com/v1.0/users/'.rawurlencode($sender).'/sendMail';
        $body = base64_encode($message->toString());
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $token = $this->accessToken();
            try {
                $response = $this->request()->timeout(20)->withToken($token)
                    ->withBody($body, 'text/plain')->post($url);
            } catch (\Throwable) {
                throw new TransportException('Graph delivery status unknown. Check before resending.');
            }
            if ($response->status() === 202) {
                return;
            }
            if ($response->status() !== 401 || $attempt === 1) {
                throw new TransportException('Graph send failed. HTTP '.$response->status());
            }
            $this->expires = 0;
        }
    }
}
