const shareLink = document.querySelector<HTMLAnchorElement>('#playlist-share');
const shareDialog = document.querySelector<HTMLDialogElement>('#playlist-share-dialog');
const shareUrl = document.querySelector<HTMLInputElement>('#playlist-share-url');
const shareStatus = document.querySelector<HTMLElement>('#playlist-share-status');

if (shareLink && shareDialog && shareUrl && shareStatus) {
  shareLink.addEventListener('click', async (event) => {
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
      return;
    }

    event.preventDefault();
    const url = shareLink.href;
    shareStatus.textContent = '';

    if (navigator.clipboard?.writeText) {
      try {
        await navigator.clipboard.writeText(url);
        shareStatus.textContent = 'Link copied.';
        return;
      } catch {
        // The dialog also works when clipboard access is denied.
      }
    }

    shareUrl.value = url;
    if (!shareDialog.open) {
      shareDialog.showModal();
    }
    shareUrl.focus();
    shareUrl.select();
  });
}
