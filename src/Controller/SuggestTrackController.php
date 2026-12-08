<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\TrackSuggestionInput;
use App\Form\TrackSuggestionType;
use App\Services\Playlist\Service\Interfaces\PlaylistServiceInterface;
use App\Services\User\Domain\User;
use App\Services\User\Domain\UserPermissionEnum;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class SuggestTrackController extends AbstractController
{
    public function __construct(
        private readonly PlaylistServiceInterface $playlists,
        #[Autowire(service: 'limiter.track_suggestion')]
        private readonly RateLimiterFactoryInterface $suggestionLimiter,
    ) {
    }

    #[Route('/playlists/{slug}/suggest', name: 'playlist_suggest_track', methods: ['GET', 'POST'])]
    #[IsGranted(UserPermissionEnum::SuggestTrack->value)]
    public function suggest(string $slug, Request $request, #[CurrentUser] User $user): Response
    {
        $playlist = $this->playlists->findPlaylistBySlug(slug: $slug) ?? throw $this->createNotFoundException();
        $input = new TrackSuggestionInput();
        $form = $this->createForm(type: TrackSuggestionType::class, data: $input, options: [
            'csrf_token_id' => 'playlist_suggest_track_' . $playlist->getId(),
        ]);
        $form->handleRequest(request: $request);

        if ($form->isSubmitted()) {
            $this->checkRateLimit(user: $user);

            if ($form->isValid()) {
                $this->playlists->suggestTrack(data: $input->toDto(playlist: $playlist, submittedBy: $user));
                $this->addFlash(type: 'track_suggested', message: 'Thanks. Your track suggestion has been submitted.');

                return $this->redirectToRoute(
                    route: 'playlist_view',
                    parameters: ['slug' => $slug],
                    status: Response::HTTP_SEE_OTHER,
                );
            }
        }

        return $this->render(view: 'playlist/suggest.html.twig', parameters: [
            'playlist' => $playlist,
            'form' => $form,
        ]);
    }

    private function checkRateLimit(User $user): void
    {
        $limit = $this->suggestionLimiter->create(key: (string) $user->getId())->consume();

        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException(
                retryAfter: max(1, $limit->getRetryAfter()->getTimestamp() - time()),
                message: 'Too many requests. Try again later.',
            );
        }
    }
}
