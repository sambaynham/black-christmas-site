<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\PlaylistDetailsInput;
use App\Form\PlaylistDetailsType;
use App\Services\Playlist\Service\Interfaces\PlaylistServiceInterface;
use App\Services\User\Domain\UserPermissionEnum;
use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class CreatePlaylistController extends AbstractController
{
    public function __construct(private readonly PlaylistServiceInterface $playlists)
    {
    }

    #[Route('/manage/playlists/create', name: 'playlist_create', methods: ['GET', 'POST'])]
    #[IsGranted(UserPermissionEnum::CreatePlaylist->value)]
    public function __invoke(Request $request): Response
    {
        $input = new PlaylistDetailsInput();
        $input->year = (new DateTimeImmutable())->format('Y');
        $form = $this->createForm(type: PlaylistDetailsType::class, data: $input);
        $form->handleRequest(request: $request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->playlists->createPlaylistFromDto(data: $input->toDto());
                $this->addFlash(type: 'playlist_created', message: 'Playlist created.');

                return $this->redirectToRoute(route: 'playlist_manage', status: Response::HTTP_SEE_OTHER);
            } catch (UniqueConstraintViolationException) {
                $form->addError(error: new FormError(message: 'Another playlist was created at the same time. Try again.'));
            }
        }

        return $this->render(view: 'playlist/create.html.twig', parameters: ['form' => $form]);
    }
}
