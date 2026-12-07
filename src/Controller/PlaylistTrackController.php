<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\AddPlaylistTrackInput;
use App\Form\AddPlaylistTrackType;
use App\Services\Playlist\Service\Interfaces\PlaylistServiceInterface;
use App\Services\User\Domain\UserPermissionEnum;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(UserPermissionEnum::AddPlaylistTrack->value)]
final class PlaylistTrackController extends AbstractController
{
    public function __construct(private readonly PlaylistServiceInterface $playlists)
    {
    }

    #[Route('/manage/playlists', name: 'playlist_manage', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render(view: 'playlist/manage.html.twig', parameters: [
            'playlists' => $this->playlists->findAllPlaylists(),
        ]);
    }

    #[Route('/manage/playlists/{id}/tracks/add', name: 'playlist_add_track', requirements: ['id' => '[1-9][0-9]*'], methods: ['GET', 'POST'])]
    public function addTrack(int $id, Request $request): Response
    {
        $playlist = $this->playlists->findPlaylist(id: $id);

        if ($playlist === null) {
            throw $this->createNotFoundException();
        }

        $artists = [];
        foreach ($this->playlists->findAllArtists() as $artist) {
            $artists[sprintf('%s (artist #%d)', $artist->getName(), $artist->getId())] = $artist;
        }

        $albums = [];
        foreach ($this->playlists->findAllAlbums() as $album) {
            $albums[sprintf('%s (%s, album #%d)', $album->getName(), $album->getReleaseDate()->format('Y'), $album->getId())] = $album;
        }

        $input = new AddPlaylistTrackInput();
        $form = $this->createForm(type: AddPlaylistTrackType::class, data: $input, options: [
            'artist_choices' => array_keys($artists),
            'album_choices' => array_keys($albums),
        ]);
        $form->handleRequest(request: $request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $input->toDto(
                artist: $artists[$input->existingArtist] ?? null,
                album: $albums[$input->existingAlbum] ?? null,
            );
            $this->playlists->addNewTrack(playlist: $playlist, data: $data);
            $this->addFlash(type: 'success', message: 'Track added to the playlist.');

            return $this->redirectToRoute(route: 'playlist_add_track', parameters: ['id' => $id], status: Response::HTTP_SEE_OTHER);
        }

        return $this->render(view: 'playlist/add-track.html.twig', parameters: [
            'playlist' => $playlist,
            'form' => $form,
            'artist_suggestions' => array_keys($artists),
            'album_suggestions' => array_keys($albums),
        ]);
    }
}
