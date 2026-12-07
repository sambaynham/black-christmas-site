<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class UserSecurityListener
{
    private const int SESSION_IDLE_SECONDS = 1800;
    private const array PROTECTED_ROUTES = [
        'user_login',
        'user_account',
        'user_logout',
        'playlist_manage',
        'playlist_create',
        'playlist_add_track',
        'playlist_suggest_track',
        'playlist_admin_view',
        'playlist_admin_edit',
        'playlist_admin_edit_track',
        'playlist_admin_delete_entry',
        'playlist_admin_delete',
    ];

    public function __construct(
        private Security $security,
        private UrlGeneratorInterface $urls,
    ) {
    }

    #[AsEventListener(priority: -10)]
    public function expireIdleSession(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest() || !$request->hasPreviousSession() || $this->security->getUser() === null) {
            return;
        }

        $lastUsed = $request->getSession()->getMetadataBag()->getLastUsed();

        if ($lastUsed > 0 && time() - $lastUsed >= self::SESSION_IDLE_SECONDS) {
            $response = $this->security->logout(validateCsrfToken: false)
                ?? new RedirectResponse(url: $this->urls->generate(name: 'user_login'));
            $event->setResponse(response: $response);
        }
    }

    #[AsEventListener]
    public function protectPrivateResponses(ResponseEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest() || !in_array($request->attributes->get('_route'), self::PROTECTED_ROUTES, true)) {
            return;
        }

        $headers = $event->getResponse()->headers;
        $headers->set(key: 'Cache-Control', values: 'no-store, private');
        $policy = "default-src 'none'; img-src 'self' data:; style-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'";
        if ($request->attributes->get('_route') === 'playlist_suggest_track') {
            $policy .= "; script-src https://www.google.com/recaptcha/ https://www.gstatic.com/recaptcha/;"
                . " frame-src https://www.google.com/recaptcha/ https://recaptcha.google.com/recaptcha/;"
                . " connect-src https://www.google.com/recaptcha/";
        }
        $headers->set(key: 'Content-Security-Policy', values: $policy);
        $headers->set(key: 'X-Frame-Options', values: 'DENY');
        $headers->set(key: 'X-Content-Type-Options', values: 'nosniff');

        if ($request->isSecure()) {
            $headers->set(key: 'Strict-Transport-Security', values: 'max-age=31536000');
        }
    }
}
