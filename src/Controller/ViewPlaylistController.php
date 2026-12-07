<?php

declare(strict_types=1);

namespace App\Controller;

use App\Services\Playlist\Service\Interfaces\PlaylistCsvExportServiceInterface;
use App\Services\Playlist\Service\Interfaces\PlaylistServiceInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

final class ViewPlaylistController extends AbstractController
{
    public function __construct(
        private readonly PlaylistServiceInterface $playlists,
        private readonly PlaylistCsvExportServiceInterface $exports,
    ) {
    }

    #[Route('/playlists', name: 'playlist_archive', methods: ['GET'])]
    public function archive(): Response
    {
        return $this->render(view: 'playlist/archive.html.twig', parameters: [
            'playlists' => $this->playlists->findPreviousPlaylists(),
        ]);
    }

    #[Route('/playlists/{slug}/download.csv', name: 'playlist_csv_download', requirements: ['slug' => '[a-z0-9]+(?:[-_][a-z0-9]+)*'], methods: ['GET'])]
    public function download(string $slug): Response
    {
        $playlist = $this->playlists->findPlaylistBySlug(slug: $slug) ?? throw $this->createNotFoundException();
        $contents = $this->exports->findBySlug(slug: $slug);

        if ($contents === null) {
            return new Response(
                content: 'The CSV is being prepared. Try again in a moment.',
                status: Response::HTTP_SERVICE_UNAVAILABLE,
                headers: ['Retry-After' => '3', 'Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store'],
            );
        }

        $response = new Response(content: $contents, headers: [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->headers->set(key: 'Content-Disposition', values: $response->headers->makeDisposition(
            disposition: ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            filename: $playlist->getSlug() . '.csv',
        ));

        return $response;
    }

    #[Route('/', name: 'homepage', methods: ['GET'])]
    #[Route('/playlists/{slug}', name: 'playlist_view', requirements: ['slug' => '[a-z0-9]+(?:[-_][a-z0-9]+)*'], methods: ['GET'])]
    public function __invoke(?string $slug = null): Response
    {
        $playlist = $slug === null
            ? $this->playlists->findLatestPlaylist()
            : ($this->playlists->findPlaylistBySlug(slug: $slug) ?? throw $this->createNotFoundException());

        return $this->render(view: 'playlist/view.html.twig', parameters: [
            'playlist' => $playlist,
            'entries' => $playlist === null ? [] : $this->playlists->findPlaylistEntries(playlist: $playlist),
        ]);
    }
}
