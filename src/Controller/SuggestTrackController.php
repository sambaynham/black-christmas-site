<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\TrackSuggestionInput;
use App\Form\TrackSuggestionType;
use App\Security\RecaptchaVerifierInterface;
use App\Services\Playlist\Service\Interfaces\PlaylistServiceInterface;
use App\Services\User\Domain\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class SuggestTrackController extends AbstractController
{
    public function __construct(
        private readonly PlaylistServiceInterface $playlists,
        private readonly RecaptchaVerifierInterface $recaptcha,
        #[Autowire(service: 'limiter.track_suggestion')]
        private readonly RateLimiterFactoryInterface $suggestionLimiter,
    ) {
    }

    #[Route('/playlists/{slug}/suggest', name: 'playlist_suggest_track', methods: ['GET', 'POST'])]
    public function suggest(string $slug, Request $request, #[CurrentUser] ?User $user = null): Response
    {
        $playlist = $this->playlists->findPlaylistBySlug(slug: $slug) ?? throw $this->createNotFoundException();
        $input = new TrackSuggestionInput();
        $form = $this->createForm(type: TrackSuggestionType::class, data: $input, options: [
            'csrf_token_id' => 'playlist_suggest_track_' . $playlist->getId(),
        ]);
        $form->handleRequest(request: $request);
        $siteKey = $this->recaptcha->siteKey();

        if ($form->isSubmitted()) {
            $this->checkRateLimit(request: $request);

            if ($form->isValid()) {
                if ($siteKey === null) {
                    $form->addError(error: new FormError(message: 'Track suggestions are temporarily unavailable.'));
                } elseif (!$this->recaptcha->verify(token: $request->request->getString('g-recaptcha-response'))) {
                    $form->addError(error: new FormError(message: 'Complete reCAPTCHA and try again.'));
                } else {
                    $this->playlists->suggestTrack(data: $input->toDto(playlist: $playlist, submittedBy: $user));
                    $this->addFlash(type: 'track_suggested', message: 'Thanks. Your track suggestion has been submitted.');

                    return $this->redirectToRoute(
                        route: 'playlist_view',
                        parameters: ['slug' => $slug],
                        status: Response::HTTP_SEE_OTHER,
                    );
                }
            }
        }

        return $this->render(view: 'playlist/suggest.html.twig', parameters: [
            'playlist' => $playlist,
            'form' => $form,
            'recaptcha_site_key' => $siteKey,
        ]);
    }

    private function checkRateLimit(Request $request): void
    {
        $limit = $this->suggestionLimiter->create(key: $request->getClientIp() ?? 'unknown')->consume();

        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException(
                retryAfter: max(1, $limit->getRetryAfter()->getTimestamp() - time()),
                message: 'Too many requests. Try again later.',
            );
        }
    }
}
