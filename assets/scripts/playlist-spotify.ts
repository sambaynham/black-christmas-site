for (const panel of document.querySelectorAll<HTMLDetailsElement>('#public-playlist-tracks details')) {
  const player = panel.querySelector<HTMLIFrameElement>('iframe[data-spotify-player]');
  const source = player?.getAttribute('src');
  if (!player || !source) {
    continue;
  }

  panel.addEventListener('toggle', () => {
    if (!panel.open) {
      player.removeAttribute('src');
    } else if (player.getAttribute('src') !== source) {
      player.setAttribute('src', source);
    }
  });
}
