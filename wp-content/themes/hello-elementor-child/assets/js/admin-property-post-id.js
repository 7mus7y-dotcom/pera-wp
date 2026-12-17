(function () {
  'use strict';

  const value = document.getElementById('pera-property-post-id-value');
  const button = document.getElementById('pera-property-post-id-copy');
  const status = document.getElementById('pera-property-post-id-status');
  if (!value || !button || !status) return;

  // Keep keyboard order consistent with the visible Publish panel layout.
  const group = document.getElementById('pera-property-post-id');
  const actions = document.getElementById('minor-publishing-actions');
  const preview = document.getElementById('preview-action');
  if (group && actions && preview && group.parentNode === actions && preview.parentNode === actions) {
    actions.insertBefore(group, preview);
  }

  function selectId() {
    const selection = window.getSelection();
    if (!selection) return null;
    const range = document.createRange();
    range.selectNodeContents(value);
    selection.removeAllRanges();
    selection.addRange(range);
    return selection;
  }

  function copyFallback() {
    const selection = selectId();
    if (!selection) return false;

    try {
      if (typeof document.execCommand === 'function' && document.execCommand('copy')) {
        selection.removeAllRanges();
        return true;
      }
    } catch (error) {
      // Leave the number selected for manual copying.
    }
    return false;
  }

  button.disabled = false;
  button.addEventListener('click', async function () {
    const id = value.textContent.trim();
    let copied = false;
    status.textContent = '';

    try {
      if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
        await navigator.clipboard.writeText(id);
        copied = true;
      }
    } catch (error) {
      // Fall back to selecting/copying the visible ID.
    }

    if (!copied) copied = copyFallback();
    status.textContent = copied ? button.dataset.copied : button.dataset.copyFailed;
  });
})();
