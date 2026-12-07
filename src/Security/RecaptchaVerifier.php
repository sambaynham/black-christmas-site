<?php

declare(strict_types=1);

namespace App\Security;

use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class RecaptchaVerifier implements RecaptchaVerifierInterface
{
    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire('%env(RECAPTCHA_SITE_KEY)%')]
        private string $siteKey,
        #[Autowire('%env(RECAPTCHA_SECRET_KEY)%')]
        #[SensitiveParameter]
        private string $secretKey,
    ) {
    }

    public function siteKey(): ?string
    {
        return $this->siteKey === '' || $this->secretKey === '' ? null : $this->siteKey;
    }

    public function verify(#[SensitiveParameter] string $token): bool
    {
        if ($this->siteKey() === null || $token === '' || strlen($token) > 4096) {
            return false;
        }

        try {
            $response = $this->httpClient->request(method: 'POST', url: 'https://www.google.com/recaptcha/api/siteverify', options: [
                'body' => ['secret' => $this->secretKey, 'response' => $token],
                'timeout' => 3,
                'max_duration' => 5,
                'max_redirects' => 0,
                'extra' => ['trace_content' => false],
            ]);
            $data = $response->toArray();

            return ($data['success'] ?? false) === true;
        } catch (ExceptionInterface) {
            return false;
        }
    }
}
