for (const panel of document.querySelectorAll<HTMLDetailsElement>('#public-playlist-tracks details')) {
  const player = panel.querySelector<HTMLIFrameElement>('iframe[data-spotify-player]');
  if (!player) {
    continue;
  }

  const placeholder = document.createComment('Spotify player');
  panel.addEventListener('toggle', () => {
    if (panel.open) {
      placeholder.replaceWith(player);
    } else {
      // Detaching the iframe ends playback even if lazy loading delays navigation.
      player.replaceWith(placeholder);
    }
  });
}
