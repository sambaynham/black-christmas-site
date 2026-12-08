<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\EditPlaylistTrackInput;
use App\Form\EditPlaylistTrackType;
use App\Form\PlaylistDetailsInput;
use App\Form\PlaylistDetailsType;
use App\Form\ConfirmRemovalType;
use App\Form\RemovalConfirmationInput;
use App\Services\Playlist\Domain\Playlist;
use App\Services\Playlist\Domain\PlaylistEntry;
use App\Services\Playlist\Service\Interfaces\PlaylistServiceInterface;
use App\Services\User\Domain\UserPermissionEnum;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/manage/playlists/{slug}/manage')]
#[IsGranted(UserPermissionEnum::AdministerPlaylist->value)]
final class PlaylistAdminController extends AbstractController
{
    public function __construct(private readonly PlaylistServiceInterface $playlists)
    {
    }

    #[Route('', name: 'playlist_admin_view', methods: ['GET'])]
    public function view(string $slug, Request $request): Response
    {
        $playlist = $this->findPlaylist(slug: $slug);
        $sort = PlaylistAdminSortEnum::tryFrom($request->query->getString('sort')) ?? PlaylistAdminSortEnum::Position;
        $descending = $request->query->getString('direction') === 'desc';
        $entries = $this->playlists->findPlaylistEntries(playlist: $playlist);
        usort($entries, static fn (PlaylistEntry $left, PlaylistEntry $right): int => $sort->compare(
            left: $left,
            right: $right,
            descending: $descending,
        ));

        return $this->render(view: 'playlist/admin.html.twig', parameters: [
            'playlist' => $playlist,
            'entries' => $entries,
            'suggestions' => $this->playlists->findTrackSuggestions(playlist: $playlist),
            'headings' => PlaylistAdminSortEnum::cases(),
            'sort' => $sort,
            'descending' => $descending,
        ]);
    }

    #[Route('/edit', name: 'playlist_admin_edit', methods: ['GET', 'POST'])]
    public function editPlaylist(string $slug, Request $request): Response
    {
        $playlist = $this->findPlaylist(slug: $slug);
        $input = PlaylistDetailsInput::fromPlaylist(playlist: $playlist);
        $form = $this->createForm(type: PlaylistDetailsType::class, data: $input, options: [
            'csrf_token_id' => 'playlist_admin_edit_' . $playlist->getId(),
        ]);
        $form->handleRequest(request: $request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->playlists->updatePlaylist(playlist: $playlist, data: $input->toDto());
            $this->addFlash(type: 'playlist_admin_status', message: 'Playlist updated.');

            return $this->redirectToRoute(route: 'playlist_admin_view', parameters: ['slug' => $slug], status: Response::HTTP_SEE_OTHER);
        }

        return $this->render(view: 'playlist/edit.html.twig', parameters: ['playlist' => $playlist, 'form' => $form]);
    }

    #[Route('/clone', name: 'playlist_admin_clone', methods: ['GET', 'POST'])]
    public function clonePlaylist(string $slug, Request $request): Response
    {
        $source = $this->findPlaylist(slug: $slug);
        $input = PlaylistDetailsInput::fromPlaylist(playlist: $source);
        $input->name = $source->getName() . ' (copy)';
        $input->year = null;
        $input->spotifyPlaylistUrl = null;
        $form = $this->createForm(type: PlaylistDetailsType::class, data: $input, options: [
            'csrf_token_id' => 'playlist_admin_clone_' . $source->getId(),
        ]);
        $form->handleRequest(request: $request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $playlist = $this->playlists->clonePlaylist(source: $source, target: $input->toDto());
                $this->addFlash(type: 'playlist_admin_status', message: 'Playlist cloned.');

                return $this->redirectToRoute(
                    route: 'playlist_admin_view',
                    parameters: ['slug' => $playlist->getSlug()],
                    status: Response::HTTP_SEE_OTHER,
                );
            } catch (UniqueConstraintViolationException) {
                $form->addError(error: new FormError(message: 'Another playlist was created at the same time. Try again.'));
            }
        }

        return $this->render(view: 'playlist/clone.html.twig', parameters: ['playlist' => $source, 'form' => $form]);
    }

    #[Route('/entries/{entryId}/edit', name: 'playlist_admin_edit_track', requirements: ['entryId' => '[1-9][0-9]*'], methods: ['GET', 'POST'])]
    public function edit(string $slug, int $entryId, Request $request): Response
    {
        $entry = $this->findEntry(slug: $slug, entryId: $entryId);
        $track = $entry->getTrack();
        $input = new EditPlaylistTrackInput(track: $track);
        $form = $this->createForm(type: EditPlaylistTrackType::class, data: $input, options: [
            'artists' => $this->playlists->findAllArtists(),
            'albums' => $this->playlists->findAllAlbums(),
            'csrf_token_id' => 'playlist_admin_edit_track_' . $entryId,
        ]);
        $form->handleRequest(request: $request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->playlists->updateTrack(track: $track, data: $input->toDto());
            $this->addFlash(type: 'playlist_admin_status', message: 'Track updated.');

            return $this->redirectToRoute(route: 'playlist_admin_view', parameters: ['slug' => $slug], status: Response::HTTP_SEE_OTHER);
        }

        return $this->render(view: 'playlist/edit-track.html.twig', parameters: [
            'playlist' => $entry->getPlaylist(),
            'track' => $track,
            'form' => $form,
        ]);
    }

    #[Route('/delete', name: 'playlist_admin_delete', methods: ['GET', 'POST'])]
    public function deletePlaylist(string $slug, Request $request): Response
    {
        $playlist = $this->findPlaylist(slug: $slug);
        $tableParameters = $this->tableParameters(slug: $slug, request: $request);
        $input = new RemovalConfirmationInput();
        $form = $this->createForm(type: ConfirmRemovalType::class, data: $input, options: [
            'action' => $this->generateUrl(route: 'playlist_admin_delete', parameters: $tableParameters),
            'csrf_token_id' => 'playlist_admin_delete_' . $playlist->getId(),
            'confirmation_label' => 'Yes, I really want to delete this playlist',
            'purge_label' => 'Purge all tracks',
            'purge_help' => 'Permanently delete every track in this playlist from the catalogue and remove it from all other playlists.',
        ]);
        $form->handleRequest(request: $request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($input->purge) {
                $this->playlists->purgePlaylist(playlist: $playlist);
                $this->addFlash(type: 'playlist_deleted', message: 'Playlist deleted and its tracks purged from the catalogue and all playlists.');
            } else {
                $this->playlists->deletePlaylist(playlist: $playlist);
                $this->addFlash(type: 'playlist_deleted', message: 'Playlist deleted. Its tracks are still in the catalogue.');
            }

            return $this->redirectToRoute(route: 'playlist_manage', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render(view: 'playlist/delete.html.twig', parameters: [
            'playlist' => $playlist,
            'form' => $form,
            'table_parameters' => $tableParameters,
        ]);
    }

    #[Route('/entries/{entryId}/delete', name: 'playlist_admin_delete_entry', requirements: ['entryId' => '[1-9][0-9]*'], methods: ['GET', 'POST'])]
    public function delete(string $slug, int $entryId, Request $request): Response
    {
        $entry = $this->findEntry(slug: $slug, entryId: $entryId);
        $tableParameters = $this->tableParameters(slug: $slug, request: $request);

        $input = new RemovalConfirmationInput();
        $form = $this->createForm(type: ConfirmRemovalType::class, data: $input, options: [
            'action' => $this->generateUrl(route: 'playlist_admin_delete_entry', parameters: $tableParameters + ['entryId' => $entryId]),
            'csrf_token_id' => 'playlist_admin_delete_entry_' . $entryId,
        ]);
        $form->handleRequest(request: $request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($input->purge) {
                $this->playlists->purgeTrack(track: $entry->getTrack());
                $this->addFlash(type: 'playlist_admin_status', message: 'Track purged from the catalogue and all playlists.');
            } else {
                $this->playlists->deletePlaylistEntry(playlistEntry: $entry);
                $this->addFlash(type: 'playlist_admin_status', message: 'Track removed from this playlist.');
            }

            return $this->redirectToRoute(route: 'playlist_admin_view', parameters: $tableParameters, status: Response::HTTP_SEE_OTHER);
        }

        return $this->render(view: 'playlist/remove-track.html.twig', parameters: [
            'entry' => $entry,
            'form' => $form,
            'table_parameters' => $tableParameters,
        ]);
    }

    /** @return array{slug: string, sort?: string, direction?: string} */
    private function tableParameters(string $slug, Request $request): array
    {
        $tableParameters = ['slug' => $slug];
        $sort = PlaylistAdminSortEnum::tryFrom($request->query->getString('sort'));

        if ($sort !== null) {
            $tableParameters['sort'] = $sort->value;
            $tableParameters['direction'] = $request->query->getString('direction') === 'desc' ? 'desc' : 'asc';
        }

        return $tableParameters;
    }

    private function findPlaylist(string $slug): Playlist
    {
        return $this->playlists->findPlaylistBySlug(slug: $slug) ?? throw $this->createNotFoundException();
    }

    private function findEntry(string $slug, int $entryId): PlaylistEntry
    {
        $entry = $this->playlists->findPlaylistEntry(id: $entryId);

        if ($entry === null || $entry->getPlaylist()->getSlug() !== $slug) {
            throw $this->createNotFoundException();
        }

        return $entry;
    }
}
