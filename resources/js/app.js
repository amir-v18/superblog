// Fetch pagination in place so the other article section and the active scroll area remain untouched.
const paginationRequests = new Map();

// Unsaved Innehåll checkbox choices by article id (true = selected). They survive pagination and live refreshes,
// and the selection form adds the ones on other pages before it submits, so no check is silently dropped.
const pendingSelection = new Map();

// Mirrors App\Support\CustomerUrl::withScheme(): "vaning18.se/x" is typed as a site, not a relative path.
function withUrlScheme(value) {
    const trimmed = value.trim();
    return /^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*(?::\d+)?(?:[/?#]|$)/i.test(trimmed) ? `https://${trimmed}` : trimmed;
}
let selectionSubmitting = false;

function selectionCheckboxes(root = document) {
    return root.querySelectorAll('input[name="selected_article_ids[]"][form="article-selection-form"]');
}

function updateUnsavedSelectionStatus() {
    const status = document.querySelector('[data-selection-unsaved]');
    if (!status) {
        return;
    }

    const count = pendingSelection.size;
    status.textContent = count === 0 ? '' : `${count} ${count === 1 ? 'osparad ändring' : 'osparade ändringar'}`;
}

// Puts unsaved choices back on checkboxes that were just rendered again. A choice is dropped when the article can
// no longer be selected or the server state already matches it.
function applyPendingSelection(root = document) {
    selectionCheckboxes(root).forEach((checkbox) => {
        if (!pendingSelection.has(checkbox.value)) {
            return;
        }

        if (checkbox.disabled || pendingSelection.get(checkbox.value) === checkbox.defaultChecked) {
            pendingSelection.delete(checkbox.value);
            return;
        }

        checkbox.checked = pendingSelection.get(checkbox.value);
    });
    // The select-all buttons need JS, so they start hidden; a re-rendered list brings them back hidden.
    root.querySelectorAll('[data-selection-bulk]').forEach((bulk) => {
        bulk.hidden = false;
    });
    updateUnsavedSelectionStatus();
}

applyPendingSelection();

// "Markera alla klara" checks every selectable article on this page of the list (articles still waiting for the AI
// stay disabled); "Avmarkera alla" clears them. Each change goes through the normal change listener above, so it is
// counted as unsaved until "Spara urval".
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-selection-bulk-action]');
    const section = button?.closest('[data-article-section]');
    if (!section) {
        return;
    }

    const check = button.dataset.selectionBulkAction === 'check';
    selectionCheckboxes(section).forEach((checkbox) => {
        if (checkbox.disabled || checkbox.checked === check) {
            return;
        }
        checkbox.checked = check;
        checkbox.dispatchEvent(new Event('change', { bubbles: true }));
    });
});

document.addEventListener('change', (event) => {
    const checkbox = event.target;
    if (!(checkbox instanceof HTMLInputElement) || !checkbox.matches('input[name="selected_article_ids[]"][form="article-selection-form"]')) {
        return;
    }

    if (checkbox.checked === checkbox.defaultChecked) {
        pendingSelection.delete(checkbox.value);
    } else {
        pendingSelection.set(checkbox.value, checkbox.checked);
    }
    updateUnsavedSelectionStatus();
});

document.addEventListener('submit', (event) => {
    const form = event.target instanceof HTMLFormElement ? event.target : null;
    if (!form?.matches('[data-article-selection-form]')) {
        return;
    }

    form.querySelectorAll('[data-offpage-selection]').forEach((input) => input.remove());
    const onPage = new Set([...selectionCheckboxes()].map((checkbox) => checkbox.value));
    const addHidden = (name, value) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        input.dataset.offpageSelection = '';
        form.append(input);
    };

    pendingSelection.forEach((selected, articleId) => {
        if (onPage.has(articleId)) {
            return;
        }
        addHidden('visible_article_ids[]', articleId);
        if (selected) {
            addHidden('selected_article_ids[]', articleId);
        }
    });

    selectionSubmitting = true;
});

window.addEventListener('beforeunload', (event) => {
    if (pendingSelection.size > 0 && !selectionSubmitting) {
        event.preventDefault();
        event.returnValue = '';
    }
});

// Reload one article list in place after AI statuses change, so the server's order (the article being rewritten
// first, then the most recently finished) shows without a page reload. Unsaved checkbox changes are kept (see
// pendingSelection), and the list waits while one of its delete dialogs is open.
async function refreshArticleSection(sectionKey) {
    const section = document.querySelector(`[data-article-section="${sectionKey}"]`);
    if (!section || section.querySelector('dialog[open]')) {
        return false;
    }

    const destination = new URL(window.location.href);
    destination.searchParams.set('flik', 'innehall');

    return updateArticleSection(sectionKey, destination.href, false);
}

document.querySelectorAll('[data-ai-status-poll-url][data-ai-status-active="true"]').forEach((section) => {
    // Set when the RSS list's order is out of date; stays set until a reload succeeds.
    let rssOrderOutdated = false;

    const poll = async () => {
        try {
            const response = await fetch(section.dataset.aiStatusPollUrl, {
                cache: 'no-store',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                throw new Error('Could not load AI article statuses.');
            }

            const result = await response.json();
            const pollError = section.querySelector('[data-ai-status-poll-error]');
            if (pollError) {
                pollError.hidden = true;
            }

            // Counted so one summary is announced per poll, instead of a live region on every row.
            let becameReady = 0;
            let becameFailed = 0;

            for (const article of result.articles ?? []) {
                const container = [...section.querySelectorAll('[data-ai-status-container]')]
                    .find((item) => item.dataset.articleId === String(article.id));
                if (!container) {
                    // The article being rewritten always sorts first, so it belongs on the RSS list's first page.
                    const rssSection = section.querySelector('[data-article-section="rss"]');
                    if (article.status === 'processing' && rssSection?.dataset.currentPage === '1') {
                        rssOrderOutdated = true;
                    }
                    continue;
                }

                const previousStatus = container.dataset.aiStatus;
                if (previousStatus !== article.status) {
                    rssOrderOutdated = true;
                    becameReady += article.status === 'ready' ? 1 : 0;
                    becameFailed += article.status === 'failed' ? 1 : 0;
                }
                container.dataset.aiStatus = article.status;
                container.querySelectorAll('[data-ai-state]').forEach((state) => {
                    state.hidden = state.dataset.aiState !== article.status;
                });

                const error = container.querySelector('[data-ai-error]');
                if (error) {
                    error.textContent = article.error || 'Försök igen eller kontakta en admin.';
                    error.hidden = article.status !== 'failed';
                }

                const retryForm = container.querySelector('[data-ai-retry-form]');
                if (retryForm) {
                    retryForm.hidden = article.status !== 'failed';
                }

                if (previousStatus !== article.status) {
                    const checkbox = container.closest('li')?.querySelector('input[name="selected_article_ids[]"]');
                    if (checkbox) {
                        checkbox.disabled = ['queued', 'processing', 'image', 'failed'].includes(article.status);
                        checkbox.defaultChecked = Boolean(article.selected);
                        checkbox.checked = pendingSelection.has(checkbox.value) && !checkbox.disabled
                            ? pendingSelection.get(checkbox.value)
                            : Boolean(article.selected);
                        applyPendingSelection(container.closest('li'));
                    }
                }
            }

            const announcer = section.querySelector('[data-ai-status-announcer]');
            if (announcer && (becameReady > 0 || becameFailed > 0)) {
                const parts = [];
                if (becameReady > 0) {
                    parts.push(becameReady === 1 ? '1 artikel är redo för granskning.' : `${becameReady} artiklar är redo för granskning.`);
                }
                if (becameFailed > 0) {
                    parts.push(becameFailed === 1 ? '1 AI-omskrivning misslyckades.' : `${becameFailed} AI-omskrivningar misslyckades.`);
                }
                announcer.textContent = parts.join(' ');
            }

            if (rssOrderOutdated && (await refreshArticleSection('rss'))) {
                rssOrderOutdated = false;
            }

            // Keep polling while a reorder is still waiting (e.g. a dialog was open), even after the AI is done.
            if (!result.has_active && !rssOrderOutdated) {
                section.dataset.aiStatusActive = 'false';
                return;
            }
        } catch {
            const pollError = section.querySelector('[data-ai-status-poll-error]');
            if (pollError) {
                pollError.hidden = false;
            }
        }

        window.setTimeout(poll, 4000);
    };

    window.setTimeout(poll, 4000);
});

async function updateArticleSection(sectionKey, destination, updateHistory = true) {
    const section = document.querySelector(`[data-article-section="${sectionKey}"]`);
    if (!section) {
        return false;
    }

    paginationRequests.get(sectionKey)?.abort();
    const controller = new AbortController();
    paginationRequests.set(sectionKey, controller);

    try {
        const response = await fetch(destination, {
            headers: {
                Accept: 'text/html',
                'X-Pagination-Section': sectionKey,
                'X-Requested-With': 'XMLHttpRequest',
            },
            signal: controller.signal,
        });

        if (!response.ok) {
            return false;
        }

        const documentFragment = new DOMParser().parseFromString(await response.text(), 'text/html');
        const replacement = documentFragment.querySelector(`[data-article-section="${sectionKey}"]`);

        if (!replacement || paginationRequests.get(sectionKey) !== controller) {
            return false;
        }

        section.replaceWith(replacement);
        applyPendingSelection(replacement);
        if (updateHistory) {
            window.history.pushState({}, '', destination);
        }
        return true;
    } catch (error) {
        if (error.name !== 'AbortError') {
            console.error('Could not load article page.', error);
        }

        return false;
    } finally {
        if (paginationRequests.get(sectionKey) === controller) {
            paginationRequests.delete(sectionKey);
        }
    }
}

document.addEventListener('click', (event) => {
    const link = event.target instanceof Element ? event.target.closest('a[data-pagination-section]') : null;

    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
    }

    const destination = new URL(link.href, window.location.href);
    if (destination.origin !== window.location.origin) {
        return;
    }

    event.preventDefault();
    updateArticleSection(link.dataset.paginationSection, destination.href);
});

window.addEventListener('popstate', () => {
    const currentUrl = new URL(window.location.href);

    document.querySelectorAll('[data-article-section]').forEach((section) => {
        const pageName = section.dataset.pageName;
        const pageInUrl = currentUrl.searchParams.get(pageName) || '1';

        if (pageInUrl !== section.dataset.currentPage) {
            updateArticleSection(section.dataset.articleSection, currentUrl.href, false);
        }
    });
});

function showArticleDeleteNotice(message, isError = false) {
    const notice = document.querySelector('[data-article-delete-notice]');
    if (!notice) {
        return;
    }

    notice.hidden = false;
    notice.textContent = message;
    notice.setAttribute('role', isError ? 'alert' : 'status');
    notice.setAttribute('aria-live', isError ? 'assertive' : 'polite');
    notice.className = isError
        ? 'fixed top-4 right-4 left-4 z-50 mx-auto max-w-md rounded-lg border border-studio-bad/40 bg-studio-bad-bg p-3 text-sm text-studio-bad shadow-xl'
        : 'fixed top-4 right-4 left-4 z-50 mx-auto max-w-md rounded-lg border border-studio-ok/30 bg-studio-live p-3 text-sm text-studio-ok shadow-xl';
}

document.addEventListener('submit', async (event) => {
    const form = event.target instanceof HTMLFormElement ? event.target : null;
    if (!form?.matches('[data-article-delete-form]')) {
        return;
    }

    event.preventDefault();

    try {
        const csrfToken = form.querySelector('input[name="_token"]')?.value;
        const response = await fetch(form.action, {
            method: 'DELETE',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
        });
        const result = await response.json().catch(() => null);

        if (!response.ok || !result?.sectionKey || !Number.isInteger(Number(result.currentPage))) {
            showArticleDeleteNotice('Artikeln kunde inte tas bort. Försök igen.', true);
            return;
        }

        try {
            localStorage.setItem('superblog-article-deleted', JSON.stringify({
                superblogId: result.superblogId,
                nonce: `${Date.now()}-${Math.random()}`,
            }));
        } catch (error) {
            console.warn('Could not notify open previews about the deleted article.', error);
        }

        pendingSelection.delete(form.closest('dialog')?.id.replace('delete-article-', '') ?? '');
        updateUnsavedSelectionStatus();

        const section = document.querySelector(`[data-article-section="${result.sectionKey}"]`);
        if (!section) {
            showArticleDeleteNotice('Artikeln har tagits bort permanent. Ladda om sidan för att uppdatera listan.');
            form.closest('dialog')?.close();
            return;
        }

        const destination = new URL(window.location.href);
        destination.searchParams.set(section.dataset.pageName, String(result.currentPage));
        window.history.replaceState({}, '', destination);
        form.closest('dialog')?.close();

        const sectionUpdated = await updateArticleSection(result.sectionKey, destination.href, false);
        showArticleDeleteNotice(sectionUpdated
            ? result.message
            : 'Artikeln har tagits bort, men listan kunde inte uppdateras. Ladda om sidan.', !sectionUpdated);
    } catch {
        showArticleDeleteNotice('Artikeln kunde inte tas bort. Kontrollera anslutningen och försök igen.', true);
    }
});

window.addEventListener('storage', (event) => {
    if (event.key !== 'superblog-article-deleted' || !event.newValue) {
        return;
    }

    const previewSuperblogId = document.body.dataset.adminPreviewSuperblogId;
    if (!previewSuperblogId) {
        return;
    }

    try {
        const change = JSON.parse(event.newValue);
        if (String(change.superblogId) === previewSuperblogId) {
            window.location.reload();
        }
    } catch {
        // Ignore malformed storage events; they do not affect the current page.
    }
});

// The editor keeps semantic blocks in the DOM and serializes plain-text runs to the versioned document.
document.querySelectorAll('[data-article-editor]').forEach((form) => {
    const title = form.querySelector('[data-editor-title]');
    const titleField = form.querySelector('[data-article-title-field]');
    const body = form.querySelector('[data-editor-body]');
    const documentField = form.querySelector('[data-article-document-field]');
    const contentField = form.querySelector('[data-article-content-field]');
    const sizeSelect = form.querySelector('[data-article-text-size]');
    const backlinkPreview = form.querySelector('[data-editor-backlinks-preview]');
    const insertLinkButtons = form.querySelectorAll('[data-article-insert-link]');
    const linkNotice = form.querySelector('[data-article-link-notice]');
    const imageInput = form.querySelector('[data-article-image-input]');
    const removeImageButton = form.querySelector('[data-remove-image]');
    const imageAltText = form.querySelector('[data-image-alt-text]');
    const imageDecorative = form.querySelector('[data-image-decorative]');
    const removeImageField = form.querySelector('[data-remove-image-field]');
    const generateImageButton = form.querySelector('[data-generate-image]');
    const generateImageStatus = form.querySelector('[data-generate-image-status]');
    const aiGeneratedField = form.querySelector('[data-image-ai-generated-field]');
    const aiImageBadge = form.querySelector('[data-ai-image-badge]');
    const saveState = form.querySelector('[data-save-state]');
    const validationSummary = document.querySelector('[data-article-validation-summary]');
    const legacyMode = form.dataset.editorMode === 'legacy';
    let savedRange = null;
    let dirty = false;
    let submitting = false;
    let lastFocusedBlock = null;

    if (!title || !titleField || !body || (!documentField && !contentField)) {
        return;
    }

    const clearFixedValidationError = (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (!target || !validationSummary) return;

        validationSummary.querySelectorAll('[data-article-validation-error]').forEach((error) => {
            const field = error.dataset.validationField;
            const isTitle = field === 'title' && (target === title || title.contains(target) || target === titleField);
            const isDocument = ['document', 'content'].includes(field)
                && (body === target || body.contains(target));
            const name = field.replace(/^([^.]+)\.(.+)$/, (_, parent, child) => `${parent}[${child.replaceAll('.', '][')}]`);
            const isField = Array.from(form.elements).some((element) => element.name === name
                && (element === target || element.contains?.(target)));

            if (isTitle || isDocument || isField) error.remove();
        });

        if (!validationSummary.querySelector('[data-article-validation-error]')) {
            validationSummary.remove();
        }
    };

    form.addEventListener('input', clearFixedValidationError);
    form.addEventListener('change', clearFixedValidationError);

    const syncImageAltRequirement = () => {
        const hasImage = Boolean(imageInput?.files?.length || (form.dataset.originalImageId && removeImageField?.value !== '1'));
        const isRequired = hasImage && !imageDecorative?.checked;
        if (imageAltText) imageAltText.required = isRequired;
        const marker = form.querySelector('[data-image-alt-required-marker]');
        if (marker) marker.hidden = !isRequired;
    };

    const syncRemoveImageButton = () => {
        if (!removeImageButton) return;
        removeImageButton.hidden = !imageInput?.files?.length && (!form.dataset.originalImageId || removeImageField?.value === '1');
    };

    const syncLinkRequirements = () => {
        ['brand'].forEach((type) => {
            const url = form.querySelector(`[data-editor-link-url="${type}"]`);
            const anchor = form.querySelector(`[data-editor-link-anchor="${type}"]`);
            const urlRequired = Boolean(anchor?.value.trim());
            const anchorRequired = Boolean(url?.value.trim());
            if (url) url.required = urlRequired;
            if (anchor) anchor.required = anchorRequired;
            const urlMarker = form.querySelector(`[data-required-marker="${type}-url"]`);
            const anchorMarker = form.querySelector(`[data-required-marker="${type}-anchor"]`);
            // Manual articles always show the stars: both customer links are required to publish, though a
            // draft can still be saved without them, so the inputs only become `required` as a pair.
            const alwaysRequired = Boolean(form.querySelector('[data-customer-links-required]'));
            if (urlMarker) urlMarker.hidden = !(urlRequired || alwaysRequired);
            if (anchorMarker) anchorMarker.hidden = !(anchorRequired || alwaysRequired);
        });
    };

    syncImageAltRequirement();
    syncRemoveImageButton();
    syncLinkRequirements();

    const newId = () => globalThis.crypto?.randomUUID?.() ?? 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (character) => {
        const random = Math.random() * 16 | 0;
        return (character === 'x' ? random : (random & 0x3 | 0x8)).toString(16);
    });

    const installLegacyListControls = () => {
        if (!legacyMode) return;
        body.querySelectorAll('ul, ol').forEach((list) => {
            if (list.parentElement?.matches('[data-legacy-list-wrapper]')) return;
            const wrapper = document.createElement('div');
            wrapper.className = 'article-editor-legacy-list';
            wrapper.dataset.legacyListWrapper = '';
            list.before(wrapper);
            wrapper.append(list);

            const removeList = document.createElement('button');
            removeList.type = 'button';
            removeList.dataset.legacyListRemove = '';
            removeList.dataset.articleUi = '';
            removeList.className = 'article-editor-list-remove';
            removeList.textContent = 'Ta bort lista';
            removeList.setAttribute('aria-label', 'Ta bort lista');
            wrapper.prepend(removeList);
        });
    };

    const syncListItemEditing = () => {
        body.querySelectorAll('li').forEach((item) => {
            let text = item.querySelector(':scope > [data-list-item-text]');
            if (!text) {
                text = document.createElement('span');
                text.dataset.listItemText = '';
                const existingContent = Array.from(item.childNodes).filter((node) =>
                    !(node instanceof Element && (node.matches('[data-article-ui], ul, ol')))
                );
                existingContent.forEach((node) => text.append(node));
                item.prepend(text);
            }
            text.dataset.placeholder = 'Skriv en punkt…';
            text.contentEditable = 'true';
            text.spellcheck = true;
            item.removeAttribute('contenteditable');
            text.dataset.listEmpty = text.textContent.trim() === '' ? 'true' : 'false';
        });
    };

    const legacyContentHtml = () => {
        const copy = body.cloneNode(true);
        copy.querySelectorAll('[data-article-ui]').forEach((control) => control.remove());
        copy.querySelectorAll('[data-list-item-text]').forEach((text) => text.replaceWith(...text.childNodes));
        copy.querySelectorAll('li').forEach((item) => {
            item.removeAttribute('data-list-item-id');
            item.removeAttribute('data-list-empty');
            item.removeAttribute('data-placeholder');
        });
        copy.querySelectorAll('[data-legacy-list-wrapper]').forEach((wrapper) => {
            const list = wrapper.querySelector(':scope > ul, :scope > ol');
            if (list) wrapper.replaceWith(list);
            else wrapper.remove();
        });
        copy.querySelectorAll('li').forEach((item) => {
            if (item.textContent.trim() === '') item.remove();
        });
        copy.querySelectorAll('ul, ol').forEach((list) => {
            if (!list.querySelector(':scope > li')) list.remove();
        });
        return copy.innerHTML;
    };

    const setDirty = () => {
        dirty = true;
        if (saveState) {
            saveState.textContent = 'Osparade ändringar';
        }
    };

    const syncBacklinks = () => {
        // Kundlänkar lists every web link in the text (each one is a customer link), once per address and text,
        // the same way the server reads them when the article is saved.
        const customerList = form.querySelector('[data-customer-link-list]');
        const customerEmpty = form.querySelector('[data-customer-link-empty]');
        if (customerList) {
            const seen = new Set();
            const items = [];
            body.querySelectorAll('a[href]').forEach((anchor) => {
                const url = anchor.getAttribute('href').trim();
                const text = anchor.textContent.replace(/\s+/g, ' ').trim();
                if (!/^https?:\/\//i.test(url) || text === '' || seen.has(`${url}\n${text}`)) return;
                seen.add(`${url}\n${text}`);
                const item = document.createElement('li');
                item.className = 'wrap-break-word';
                const address = document.createElement('span');
                address.className = 'break-all text-studio-muted';
                address.textContent = url;
                item.append(`”${text}” → `, address);
                items.push(item);
            });
            customerList.replaceChildren(...items);
            customerList.hidden = items.length === 0;
            if (customerEmpty) customerEmpty.hidden = items.length > 0;
        }

        if (!backlinkPreview) {
            return;
        }

        const brandUrl = form.querySelector('[data-editor-link-url="brand"]')?.value.trim() ?? '';
        const brandText = form.querySelector('[data-editor-link-anchor="brand"]')?.value.trim() ?? '';
        let hasBrand = false;
        try {
            hasBrand = ['http:', 'https:'].includes(new URL(withUrlScheme(brandUrl)).protocol) && Boolean(brandText);
        } catch {}
        const brandRow = form.querySelector('[data-editor-brand-row]');
        const brandPreviewLink = form.querySelector('[data-editor-brand-preview]');
        if (brandRow) brandRow.hidden = !hasBrand;
        if (hasBrand && brandPreviewLink) {
            brandPreviewLink.href = brandUrl;
            brandPreviewLink.textContent = brandText;
        }
        backlinkPreview.hidden = !hasBrand;
    };

    const syncInsertLinkButton = () => {
        const hasText = Array.from(body.querySelectorAll('[contenteditable="true"]'))
            .some((editable) => editable.textContent.trim() !== '');
        insertLinkButtons.forEach((button) => { button.disabled = !hasText; });
    };

    syncBacklinks();
    syncInsertLinkButton();

    const updateHeadingButton = () => {
        const blocks = Array.from(body.querySelectorAll('[data-editor-block]'));
        const selected = currentTextBlock();
        const insertionIndex = selected?.parentElement === body ? blocks.indexOf(selected) + 1 : blocks.length;
        const hasH2 = legacyMode
            ? body.querySelector('h2') !== null
            : blocks.slice(0, insertionIndex).some((block) => block.dataset.blockType === 'heading' && block.dataset.level === '2');
        const h3Button = form.querySelector('[data-article-add-block="h3"]');
        if (h3Button) h3Button.disabled = !hasH2;
    };

    const articleStructureIsValid = (blocks) => {
        const introductions = blocks.filter((block) => block.dataset.blockType === 'introduction');
        if (introductions.length !== 1 || blocks[0] !== introductions[0]) return false;

        let hasH2 = false;
        for (const block of blocks) {
            if (block.dataset.blockType !== 'heading') continue;
            if (block.dataset.level === '2') hasH2 = true;
            if (block.dataset.level === '3' && !hasH2) return false;
        }
        return true;
    };

    const sameRun = (left, right) => left.text !== '' && left.href === right.href && left.size === right.size
        && JSON.stringify(left.marks) === JSON.stringify(right.marks);

    const readRuns = (root) => {
        const runs = [];
        const visit = (node, marks = [], size = 'normal', href = undefined) => {
            if (node.nodeType === Node.TEXT_NODE) {
                const text = node.nodeValue ?? '';
                if (!text) return;
                const run = { text, marks: [...new Set(marks)], size };
                if (href !== undefined) run.href = href;
                const previous = runs.at(-1);
                if (previous && sameRun(previous, run)) previous.text += run.text;
                else runs.push(run);
                return;
            }
            if (!(node instanceof Element)) return;
            if (node.hasAttribute('data-article-ui')) return;
            const tag = node.tagName.toLowerCase();
            if (tag === 'br') {
                visit(document.createTextNode('\n'), marks, size, href);
                return;
            }
            const nextMarks = [...marks];
            if (tag === 'b' || tag === 'strong') nextMarks.push('bold');
            if (tag === 'i' || tag === 'em') nextMarks.push('italic');
            const nextSize = node.matches('span[data-text-size]') && ['small', 'normal', 'large'].includes(node.dataset.textSize)
                ? node.dataset.textSize : size;
            const nextHref = tag === 'a' ? node.getAttribute('href') ?? undefined : href;
            node.childNodes.forEach((child) => visit(child, nextMarks, nextSize, nextHref));
        };
        root.childNodes.forEach((node) => visit(node));
        return runs;
    };

    const readDocument = () => {
        const blocks = [];
        const usedIds = new Set();
        body.querySelectorAll(':scope > [data-editor-block]').forEach((wrapper) => {
            const block = { id: wrapper.dataset.blockId || newId(), type: wrapper.dataset.blockType };
            while (usedIds.has(block.id)) block.id = newId();
            wrapper.dataset.blockId = block.id;
            usedIds.add(block.id);
            if (['introduction', 'paragraph'].includes(block.type)) {
                block.runs = readRuns(wrapper.querySelector('[data-editor-text]'));
            } else if (block.type === 'heading') {
                block.level = Number(wrapper.dataset.level);
                block.runs = readRuns(wrapper.querySelector('[data-editor-text]'));
            } else if (block.type === 'list') {
                const list = wrapper.querySelector('[data-editor-list]');
                block.style = list?.tagName === 'OL' ? 'numbered' : 'bullet';
                block.items = Array.from(list?.querySelectorAll(':scope > li') ?? []).flatMap((item) => {
                    const runs = readRuns(item.querySelector(':scope > [data-list-item-text]'));
                    if (!runs.some((run) => run.text.trim() !== '')) return [];
                    if (!item.dataset.listItemId || usedIds.has(item.dataset.listItemId)) item.dataset.listItemId = newId();
                    usedIds.add(item.dataset.listItemId);
                    return [{ id: item.dataset.listItemId, runs }];
                });
                if (block.items.length === 0) return;
            } else if (block.type === 'image') {
                block.media_id = Number(wrapper.dataset.mediaId || 0);
                block.caption = wrapper.querySelector('[data-editor-caption]')?.textContent.trim() ?? '';
            } else {
                return;
            }
            blocks.push(block);
        });
        return { version: 1, blocks };
    };

    const syncFields = () => {
        titleField.value = title.textContent.replace(/\s+/g, ' ').trim();
        if (documentField) documentField.value = JSON.stringify(readDocument());
        if (contentField) contentField.value = legacyContentHtml();
        syncListItemEditing();
        const introduction = body.querySelector('[data-block-type="introduction"] [data-editor-text]');
        const introductionProxy = form.querySelector('[data-introduction-required-proxy]');
        if (introductionProxy) introductionProxy.value = introduction?.textContent.trim() ? 'present' : '';
        syncBacklinks();
        syncInsertLinkButton();
        updateHeadingButton();
    };

    const blockButtons = () => `<div class="article-editor-block-controls" role="group" aria-label="Blockkontroller">
        <button type="button" data-block-move="up" aria-label="Flytta block upp" title="Flytta upp">↑</button>
        <button type="button" data-block-move="down" aria-label="Flytta block ned" title="Flytta ned">↓</button>
        <button type="button" class="article-editor-block-remove" data-block-remove aria-label="Ta bort block" title="Ta bort block">X</button>
    </div>`;

    const makeWrapper = (type, level = null) => {
        const wrapper = document.createElement('div');
        wrapper.className = 'article-editor-block group';
        wrapper.dataset.editorBlock = '';
        wrapper.dataset.blockId = newId();
        wrapper.dataset.blockType = type;
        if (type === 'introduction') {
            wrapper.innerHTML = '<span class="article-editor-required-mark" aria-hidden="true">*</span>';
        } else {
            wrapper.innerHTML = blockButtons();
        }

        if (type === 'paragraph' || type === 'introduction' || type === 'heading') {
            const tag = type === 'heading' ? `h${level}` : 'p';
            if (type === 'heading') wrapper.dataset.level = String(level);
            const text = document.createElement(tag);
            text.dataset.editorText = '';
            text.dataset.placeholder = type === 'introduction' ? 'Skriv en inledning…' : type === 'heading' ? 'Skriv en rubrik…' : 'Skriv ett stycke…';
            text.contentEditable = 'true';
            text.spellcheck = true;
            if (type === 'introduction') text.setAttribute('aria-label', 'Inledning (obligatorisk)');
            wrapper.append(text);
        } else if (type === 'list') {
            const list = document.createElement(level === 'numbered' ? 'ol' : 'ul');
            list.dataset.editorList = '';
            const item = document.createElement('li');
            item.dataset.listItemId = newId();
            const text = document.createElement('span');
            text.dataset.listItemText = '';
            text.dataset.placeholder = 'Skriv en punkt…';
            text.contentEditable = 'true';
            text.spellcheck = true;
            item.append(text);
            list.append(item);
            wrapper.append(list);
        } else if (type === 'image') {
            wrapper.dataset.mediaId = String(form.dataset.originalImageId || 0);
            wrapper.innerHTML += `<figure data-editor-image-block><div data-image-placeholder class="rounded-lg border border-dashed border-studio-line p-8 text-center text-sm text-studio-muted">Välj en bild för att visa den här.</div><figcaption data-editor-caption data-placeholder="Lägg till en valfri bildtext…" contenteditable="true" spellcheck="true"></figcaption></figure>`;
        }

        return wrapper;
    };

    const currentTextBlock = () => {
        const selection = window.getSelection();
        const node = selection?.anchorNode;
        const element = node instanceof Element ? node : node?.parentElement;
        return element?.closest('[data-editor-block]') ?? lastFocusedBlock;
    };

    const insertAfterFocus = (wrapper) => {
        const selected = currentTextBlock();
        if (selected?.parentElement === body) selected.after(wrapper);
        else body.append(wrapper);
    };

    const focusAtEnd = (element) => {
        element.focus();
        const range = document.createRange();
        range.selectNodeContents(element);
        range.collapse(false);
        const selection = window.getSelection();
        selection.removeAllRanges();
        selection.addRange(range);
    };

    const updateBlockControls = () => {
        const blocks = Array.from(body.querySelectorAll(':scope > [data-editor-block]'));
        body.querySelectorAll('[data-block-move]').forEach((button) => {
            const wrapper = button.closest('[data-editor-block]');
            const index = blocks.indexOf(wrapper);
            const nextIndex = index + (button.dataset.blockMove === 'up' ? -1 : 1);
            if (index < 0 || nextIndex < 0 || nextIndex >= blocks.length) {
                button.disabled = true;
                return;
            }
            const candidate = [...blocks];
            [candidate[index], candidate[nextIndex]] = [candidate[nextIndex], candidate[index]];
            button.disabled = !articleStructureIsValid(candidate);
        });
        body.querySelectorAll('[data-block-remove]').forEach((button) => {
            const wrapper = button.closest('[data-editor-block]');
            const candidate = blocks.filter((block) => block !== wrapper);
            const breaksArticleStructure = !articleStructureIsValid(candidate);
            button.disabled = breaksArticleStructure;
            button.title = breaksArticleStructure ? 'Behåll introduktionen först och ta bort underrubriker före rubriker' : 'Ta bort block';
            button.setAttribute('aria-label', breaksArticleStructure
                ? 'Den här ändringen skulle bryta artikelns introduktions- eller rubrikordning'
                : 'Ta bort block');
        });
        updateHeadingButton();
    };

    const updateImagePreview = (file) => {
        if (!file) return;
        const url = URL.createObjectURL(file);
        const imageBlock = body.querySelector('[data-editor-block][data-block-type="image"]');
        if (imageBlock) {
            imageBlock.dataset.mediaId = String(form.dataset.originalImageId || 0);
            const placeholder = imageBlock.querySelector('[data-image-placeholder]');
            if (placeholder) placeholder.outerHTML = `<img data-editor-image alt="" class="mx-auto h-auto max-h-[32rem] max-w-full rounded-md">`;
            const image = imageBlock.querySelector('[data-editor-image]');
            image.src = url;
            image.alt = form.querySelector('[data-image-alt-text]')?.value ?? '';
        } else {
            let legacyPreview = form.querySelector('[data-legacy-image-preview]');
            if (!legacyPreview) {
                legacyPreview = document.createElement('figure');
                legacyPreview.className = 'mt-8';
                legacyPreview.dataset.legacyImagePreview = '';
                body.before(legacyPreview);
            }
            let legacyImage = legacyPreview.querySelector('img');
            if (!legacyImage) {
                legacyImage = document.createElement('img');
                legacyImage.className = 'mx-auto h-auto max-h-[32rem] max-w-full rounded-md';
                legacyPreview.append(legacyImage);
            }
            legacyImage.src = url;
            legacyImage.alt = form.querySelector('[data-image-alt-text]')?.value ?? '';
        }
    };

    const formatSelection = (command) => {
        const selection = window.getSelection();
        if (!selection?.rangeCount || selection.isCollapsed || !body.contains(selection.anchorNode)) return;
        document.execCommand(command, false);
        const oldTag = command === 'bold' ? 'B' : 'I';
        const newTag = command === 'bold' ? 'STRONG' : 'EM';
        body.querySelectorAll(oldTag.toLowerCase()).forEach((old) => {
            const replacement = document.createElement(newTag.toLowerCase());
            replacement.append(...old.childNodes);
            old.replaceWith(replacement);
        });
        setDirty();
        syncFields();
    };

    const editableFor = (node) => {
        const element = node instanceof Element ? node : node?.parentElement;
        return element?.closest('[contenteditable="true"]') ?? null;
    };

    const selectedRange = () => {
        const selection = window.getSelection();
        let range = selection?.rangeCount ? selection.getRangeAt(0).cloneRange() : null;
        const rangeEditable = range && body.contains(range.commonAncestorContainer)
            ? editableFor(range.startContainer)
            : null;
        if (!rangeEditable || rangeEditable !== editableFor(range.endContainer) || !range.toString().trim()) return null;

        return range;
    };

    const showLinkNotice = (message) => {
        if (!linkNotice) return;
        linkNotice.textContent = message;
        linkNotice.hidden = false;
    };

    const insertLinkFromSelection = () => {
        const range = selectedRange();
        if (!range) {
            showLinkNotice('Markera först texten i artikeln som ska bli en länk.');
            return;
        }

        savedRange = range.cloneRange();
        // Editing an existing link starts from its address; a new link starts empty.
        const selectedAnchor = Array.from(body.querySelectorAll('a')).find((anchor) => range.intersectsNode(anchor));
        openLinkPopover(range.toString().trim(), selectedAnchor?.getAttribute('href') ?? '');
    };

    // Inline panel instead of window.prompt(): shows the link text and validates in place. Every link is a customer
    // link, and an article may have several, so a new link never replaces another one.
    const linkPopover = form.querySelector('[data-link-popover]');
    let linkPopoverRange = null; // The selection the link is for, even if the user clicks into the text meanwhile.

    const closeLinkPopover = () => {
        if (!linkPopover || linkPopover.hidden) return;
        linkPopover.hidden = true;
        const button = form.querySelector('[data-article-insert-link]');
        if (button && !button.disabled) button.focus();
    };

    const openLinkPopover = (text, initialUrl) => {
        if (!linkPopover) return;
        linkPopoverRange = savedRange?.cloneRange() ?? null;
        linkPopover.querySelector('[data-link-popover-heading]').textContent = 'Infoga länk';
        linkPopover.querySelector('[data-link-popover-text]').textContent = text;
        const urlField = linkPopover.querySelector('[data-link-popover-url]');
        urlField.value = initialUrl;
        urlField.placeholder = 'https://';
        const error = linkPopover.querySelector('[data-link-popover-error]');
        error.hidden = true;
        error.textContent = '';
        if (linkNotice) linkNotice.hidden = true;
        linkPopover.hidden = false;
        urlField.focus();
        urlField.select();
    };

    const linkUrlError = (href) => {
        if (href === '') return 'Ange en webbadress.';
        if (href.length > 2048) return 'Länken får innehålla högst 2 048 tecken.';
        if (href.startsWith('//')) return 'Webbadresser som börjar med // är inte tillåtna.';

        let protocol = '';
        try { protocol = new URL(href, window.location.origin).protocol; } catch {}
        if (!['http:', 'https:'].includes(protocol) || !/^https?:\/\//i.test(href)) {
            return 'Länkar måste börja med http eller https.';
        }

        return null;
    };

    const applyLinkPopover = () => {
        const urlField = linkPopover.querySelector('[data-link-popover-url]');
        const href = withUrlScheme(urlField.value);
        urlField.value = href;
        const error = linkPopover.querySelector('[data-link-popover-error]');
        const message = linkUrlError(href);
        if (message) {
            error.textContent = message;
            error.hidden = false;
            linkPopover.querySelector('[data-link-popover-url]').focus();
            return;
        }

        linkPopover.hidden = true;
        savedRange = linkPopoverRange?.cloneRange() ?? savedRange;
        if (insertSelectedLink(href)) {
            if (linkNotice) linkNotice.hidden = true;
            // Back to the text, with the cursor right after the new link.
            const cursor = savedRange?.cloneRange();
            editableFor(cursor?.startContainer)?.focus();
            if (cursor) {
                window.getSelection()?.removeAllRanges();
                window.getSelection()?.addRange(cursor);
            }
        }
    };

    linkPopover?.querySelector('[data-link-popover-apply]')?.addEventListener('click', applyLinkPopover);
    linkPopover?.querySelector('[data-link-popover-cancel]')?.addEventListener('click', closeLinkPopover);
    linkPopover?.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            closeLinkPopover();
        } else if (event.key === 'Enter' && event.target instanceof HTMLInputElement) {
            // Enter would otherwise submit the whole article form.
            event.preventDefault();
            applyLinkPopover();
        }
    });

    const insertSelectedLink = (href) => {
        const range = savedRange?.cloneRange() ?? null;
        if (!range || !body.contains(range.commonAncestorContainer) || !range.toString().trim()) {
            showLinkNotice('Markera först texten i artikeln som ska bli en länk.');
            return false;
        }

        const selectedText = range.toString().trim();
        if (selectedText.length > 255) {
            showLinkNotice('En länktext får innehålla högst 255 tecken.');
            return false;
        }
        const fragment = range.extractContents();

        // A selected link is replaced rather than nested inside another anchor.
        fragment.querySelectorAll?.('a').forEach((anchor) => anchor.replaceWith(...anchor.childNodes));
        const anchor = document.createElement('a');
        anchor.href = href;
        anchor.rel = 'sponsored';
        anchor.dataset.articleProductLink = '';
        anchor.append(fragment);
        range.insertNode(anchor);
        syncBacklinks();

        const cursor = document.createRange();
        cursor.setStartAfter(anchor);
        cursor.collapse(true);
        const selection = window.getSelection();
        selection?.removeAllRanges();
        selection?.addRange(cursor);
        savedRange = cursor.cloneRange();
        lastFocusedBlock = anchor.closest('[data-editor-block]');

        setDirty();
        syncFields();
        return true;
    };

    insertLinkButtons.forEach((button) => {
        button.addEventListener('click', () => insertLinkFromSelection());
    });

    document.addEventListener('selectionchange', () => {
        const selection = window.getSelection();
        if (selection?.rangeCount && body.contains(selection.anchorNode)) {
            savedRange = selection.getRangeAt(0).cloneRange();
            lastFocusedBlock = currentTextBlock();
            if (selection.toString().trim() && linkNotice) linkNotice.hidden = true;
        }
    });

    form.addEventListener('focusin', (event) => {
        const editable = event.target instanceof Element ? event.target.closest('[contenteditable="true"]') : null;
        if (editable && body.contains(editable)) lastFocusedBlock = editable.closest('[data-editor-block]');
    });

    form.addEventListener('input', () => {
        setDirty();
        syncFields();
    });
    form.querySelectorAll('[data-editor-link-url], [data-editor-link-anchor], [data-image-alt-text], [data-image-decorative]').forEach((input) => {
        const updateValue = () => {
            setDirty();
            syncFields();
            syncImageAltRequirement();
            syncLinkRequirements();
            if (input.matches('[data-image-alt-text], [data-image-decorative]')) {
                const alt = form.querySelector('[data-image-decorative]')?.checked
                    ? ''
                    : form.querySelector('[data-image-alt-text]')?.value ?? '';
                form.querySelectorAll('[data-editor-image], [data-legacy-image-preview] img').forEach((image) => { image.alt = alt; });
            }
        };
        input.addEventListener('input', updateValue);
        input.addEventListener('change', updateValue);
    });

    form.addEventListener('paste', (event) => {
        if (!body.contains(event.target)) return;
        event.preventDefault();
        document.execCommand('insertText', false, event.clipboardData?.getData('text/plain') ?? '');
    });

    form.addEventListener('keydown', (event) => {
        const editable = event.target instanceof Element ? event.target.closest('[contenteditable="true"]') : null;
        if (!editable || !body.contains(editable)) return;
        const wrapper = editable.closest('[data-editor-block]');
        if (event.key === 'Enter' && editable === title) {
            event.preventDefault();
            return;
        }

        if (event.key === 'Enter' && !event.shiftKey && (editable.matches('[data-editor-text]') || (legacyMode && editable.matches('p, h2, h3')))) {
            event.preventDefault();
            document.execCommand('insertLineBreak', false);
            setDirty();
            syncFields();
            return;
        }

        if (editable.matches('[data-list-item-text]') && ['Enter', 'Backspace'].includes(event.key)) {
            const selection = window.getSelection();
            const range = selection?.rangeCount ? selection.getRangeAt(0) : null;
            const item = editable.closest('li');
            const list = item?.parentElement;
            const listContainer = item?.closest('[data-legacy-list-wrapper]')
                ?? item?.closest('[data-editor-block][data-block-type="list"]');
            if (!range || !item || !list || !['UL', 'OL'].includes(list.tagName) || !listContainer) return;

            const beforeCaret = range.cloneRange();
            beforeCaret.selectNodeContents(editable);
            beforeCaret.setEnd(range.startContainer, range.startOffset);
            const atStart = beforeCaret.toString() === '';
            const empty = editable.textContent.trim() === '';
            const items = Array.from(list.querySelectorAll(':scope > li'));
            const index = items.indexOf(item);
            const previousItem = items[index - 1];
            const nextItem = items[index + 1];

            if (event.key === 'Backspace' && range.collapsed && atStart) {
                event.preventDefault();
                if (empty) {
                    item.remove();
                    const remainingItems = Array.from(list.querySelectorAll(':scope > li'));
                    if (remainingItems.length > 0) {
                        const target = previousItem ?? nextItem ?? remainingItems[0];
                        focusAtEnd(target.querySelector(':scope > [data-list-item-text]'));
                    } else {
                        const paragraph = legacyMode ? document.createElement('p') : makeWrapper('paragraph');
                        if (legacyMode) {
                            paragraph.contentEditable = 'true';
                            paragraph.dataset.placeholder = 'Skriv ett stycke…';
                        }
                        listContainer.replaceWith(paragraph);
                        focusAtEnd(paragraph.querySelector?.('[data-editor-text]') ?? paragraph);
                    }
                } else if (previousItem) {
                    const previousText = previousItem.querySelector(':scope > [data-list-item-text]');
                    while (editable.firstChild) previousText.append(editable.firstChild);
                    item.remove();
                    focusAtEnd(previousText);
                }
                setDirty();
                syncFields();
                updateBlockControls();
                return;
            }

            if (event.key === 'Enter' && !event.shiftKey) {
                event.preventDefault();
                if (empty && range.collapsed) {
                    item.remove();
                    const paragraph = legacyMode ? document.createElement('p') : makeWrapper('paragraph');
                    if (legacyMode) {
                        paragraph.contentEditable = 'true';
                        paragraph.dataset.placeholder = 'Skriv ett stycke…';
                    }
                    if (list.querySelector(':scope > li')) listContainer.after(paragraph);
                    else listContainer.replaceWith(paragraph);
                    focusAtEnd(paragraph.querySelector?.('[data-editor-text]') ?? paragraph);
                    setDirty();
                    syncFields();
                    updateBlockControls();
                    return;
                }

                range.deleteContents();
                range.collapse(true);
                const remainderRange = range.cloneRange();
                remainderRange.setEnd(editable, editable.childNodes.length);
                const remainder = remainderRange.extractContents();
                const newItem = document.createElement('li');
                if (item.dataset.listItemId) newItem.dataset.listItemId = newId();
                const newText = document.createElement('span');
                newText.dataset.listItemText = '';
                newText.dataset.placeholder = 'Skriv en punkt…';
                newText.contentEditable = 'true';
                newText.spellcheck = true;
                newText.append(remainder);
                newItem.append(newText);
                item.after(newItem);
                syncListItemEditing();
                setDirty();
                syncFields();
                focusAtEnd(newText);
                updateBlockControls();
                return;
            }
        }

        if (event.key === 'Backspace' && wrapper && editable.matches('[data-editor-text]')) {
            const selection = window.getSelection();
            const range = selection?.rangeCount ? selection.getRangeAt(0) : null;
            if (range?.collapsed) {
                const before = range.cloneRange();
                before.selectNodeContents(editable);
                before.setEnd(range.startContainer, range.startOffset);
                if (before.toString() === '') {
                    const previous = wrapper.previousElementSibling;
                    if (previous?.matches('[data-editor-block]')) {
                        event.preventDefault();
                        const previousText = previous.querySelector('[data-editor-text]');
                        if (previousText) {
                            while (editable.firstChild) previousText.append(editable.firstChild);
                            wrapper.remove();
                            focusAtEnd(previousText);
                            setDirty();
                            syncFields();
                        }
                    }
                }
            }
        }
    });

    form.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const removeLegacyList = target?.closest('[data-legacy-list-remove]');
        if (removeLegacyList && body.contains(removeLegacyList)) {
            event.preventDefault();
            removeLegacyList.closest('[data-legacy-list-wrapper]')?.remove();
            setDirty();
            syncFields();
            return;
        }
        const control = target?.closest('[data-block-move], [data-block-remove]');
        if (control && body.contains(control)) {
            event.preventDefault();
            const wrapper = control.closest('[data-editor-block]');
            const blocks = Array.from(body.querySelectorAll(':scope > [data-editor-block]'));
            if (control.matches('[data-block-remove]')) {
                if (wrapper.dataset.blockType === 'introduction') return;
                if (!articleStructureIsValid(blocks.filter((block) => block !== wrapper))) return;
                if (wrapper.dataset.blockType === 'image' && String(form.dataset.originalImageId || '') === String(wrapper.dataset.mediaId || '')) {
                    removeImageField.value = '1';
                }
                if (wrapper.dataset.blockType === 'image' && imageInput) {
                    imageInput.value = '';
                    if (aiGeneratedField) aiGeneratedField.value = '0';
                    syncThumbnail();
                }
                wrapper.remove();
            } else {
                const index = blocks.indexOf(wrapper);
                const nextIndex = index + (control.dataset.blockMove === 'up' ? -1 : 1);
                if (index < 0 || nextIndex < 0 || nextIndex >= blocks.length) return;
                const candidate = [...blocks];
                [candidate[index], candidate[nextIndex]] = [candidate[nextIndex], candidate[index]];
                if (!articleStructureIsValid(candidate)) return;
                if (control.dataset.blockMove === 'up') {
                    wrapper.parentElement.insertBefore(wrapper, wrapper.previousElementSibling);
                } else {
                    wrapper.parentElement.insertBefore(wrapper.nextElementSibling, wrapper);
                }
            }
            setDirty();
            updateBlockControls();
            syncFields();
            syncImageAltRequirement();
            syncRemoveImageButton();
            return;
        }

        if (target?.closest('[data-article-command]')) {
            event.preventDefault();
            formatSelection(target.closest('[data-article-command]').dataset.articleCommand);
        }
    });

    form.querySelectorAll('[data-article-command], [data-article-insert-link]').forEach((button) => button.addEventListener('mousedown', (event) => event.preventDefault()));

    sizeSelect?.addEventListener('change', () => {
        const selection = window.getSelection();
        if (!savedRange || !selection || !body.contains(savedRange.commonAncestorContainer) || savedRange.collapsed) return;
        selection.removeAllRanges();
        selection.addRange(savedRange);
        document.execCommand('fontSize', false, '7');
        body.querySelectorAll('font[size="7"]').forEach((font) => {
            const span = document.createElement('span');
            span.dataset.textSize = sizeSelect.value;
            span.append(...font.childNodes);
            font.replaceWith(span);
        });
        selection.removeAllRanges();
        setDirty();
        syncFields();
    });

    form.querySelectorAll('[data-article-add-block]').forEach((button) => {
        button.addEventListener('mousedown', (event) => event.preventDefault());
        button.addEventListener('click', () => {
            const requested = button.dataset.articleAddBlock;
            if (requested === 'h3' && button.disabled) return;
            if (legacyMode) {
                const tag = requested === 'paragraph' ? 'p' : requested === 'bullet' ? 'ul' : requested === 'numbered' ? 'ol' : requested;
                const block = document.createElement(tag);
                if (tag === 'ul' || tag === 'ol') block.innerHTML = '<li><span data-list-item-text data-placeholder="Skriv en punkt…" contenteditable="true" spellcheck="true"></span></li>';
                body.append(block);
                installLegacyListControls();
                syncListItemEditing();
                const editable = block.matches('ul,ol') ? block.querySelector('[data-list-item-text]') : block;
                editable.contentEditable = 'true';
                editable.focus();
            } else {
                const type = ['bullet', 'numbered'].includes(requested) ? 'list' : requested === 'paragraph' ? 'paragraph' : 'heading';
                const wrapper = makeWrapper(type, type === 'heading' ? Number(requested.slice(1)) : requested);
                insertAfterFocus(wrapper);
                const editable = wrapper.querySelector('[data-editor-text], [data-list-item-text]');
                syncListItemEditing();
                editable?.focus();
            }
            setDirty();
            updateBlockControls();
            syncFields();
        });
    });

    let fillingGeneratedImage = false;
    let foundPhotoCredit = null;

    // tone: 'muted' while working, 'ok' when done, 'bad' on errors.
    const showGenerateImageStatus = (message, tone = 'muted') => {
        if (!generateImageStatus) return;
        generateImageStatus.textContent = message;
        generateImageStatus.hidden = message === '';
        generateImageStatus.classList.toggle('text-studio-bad', tone === 'bad');
        generateImageStatus.classList.toggle('text-studio-ok', tone === 'ok');
        generateImageStatus.classList.toggle('font-medium', tone !== 'muted');
        generateImageStatus.classList.toggle('text-studio-muted', tone === 'muted');
    };

    const thumbnailWrap = form.querySelector('[data-image-thumbnail-wrap]');
    const thumbnail = form.querySelector('[data-image-thumbnail]');
    const thumbnailLoading = form.querySelector('[data-image-thumbnail-loading]');
    const hasCurrentImage = () => Boolean(imageInput?.files?.length
        || (form.dataset.originalImageId && removeImageField?.value !== '1'));
    const syncThumbnail = ({ loading = false } = {}) => {
        if (!thumbnailWrap || !thumbnail) return;
        const file = imageInput?.files?.[0];
        if (file) {
            if (thumbnail.dataset.objectUrl) URL.revokeObjectURL(thumbnail.dataset.objectUrl);
            thumbnail.dataset.objectUrl = URL.createObjectURL(file);
            thumbnail.src = thumbnail.dataset.objectUrl;
        }
        const showImage = hasCurrentImage() && Boolean(thumbnail.getAttribute('src'));
        thumbnail.hidden = !showImage;
        if (thumbnailLoading) thumbnailLoading.hidden = !loading;
        thumbnailWrap.hidden = !showImage && !loading;
    };

    imageInput?.addEventListener('change', () => {
        const file = imageInput.files?.[0];
        // A file the user picks is theirs; only a generated one carries the AI label.
        if (aiGeneratedField) aiGeneratedField.value = fillingGeneratedImage && file ? '1' : '0';
        if (aiImageBadge) aiImageBadge.hidden = !(fillingGeneratedImage && file);
        setPhotoCredit(file ? foundPhotoCredit : null);
        if (!file) return;
        removeImageField.value = '0';
        syncThumbnail();
        if (!legacyMode && !body.querySelector('[data-block-type="image"]')) {
            // A new image goes right under the introduction; the block can be moved afterwards.
            const imageBlock = makeWrapper('image');
            const introduction = body.querySelector(':scope > [data-block-type="introduction"]');
            if (introduction) introduction.after(imageBlock);
            else insertAfterFocus(imageBlock);
        }
        updateImagePreview(file);
        syncImageAltRequirement();
        syncRemoveImageButton();
        setDirty();
        syncFields();
    });

    const findImageButton = form.querySelector('[data-find-image]');
    const creditFields = form.querySelectorAll('[data-image-credit-field]');
    const imageCredit = form.querySelector('[data-image-credit]');
    // The credit travels with the found file in hidden fields and is shown under the thumbnail; any other new
    // image (an upload, an AI image or none) clears it, so a file never carries someone else's credit.
    const setPhotoCredit = (credit) => {
        creditFields.forEach((field) => { field.value = credit?.[field.dataset.imageCreditField] ?? ''; });
        if (!imageCredit) return;
        imageCredit.hidden = !credit;
        imageCredit.textContent = credit ? `Foto: ${credit.source_name}` : '';
    };

    // "Hitta fri bild" and "Generera bild med AI" both fetch an image and put it in the image field like an
    // upload; nothing is stored until the article is saved.
    const fillImageFrom = async (button, { kind, body: requestBody, busyLabel, busyStatus, okStatus, failStatus, doneLabel }) => {
        const label = button.querySelector('[data-image-button-label]');
        const idleLabel = label?.textContent ?? '';
        const otherButtons = [findImageButton, generateImageButton].filter((other) => other && other !== button);
        button.disabled = true;
        otherButtons.forEach((other) => { other.disabled = true; });
        button.setAttribute('aria-busy', 'true');
        if (label) label.textContent = busyLabel;
        showGenerateImageStatus(busyStatus);
        syncThumbnail({ loading: true });
        let filled = false;

        try {
            const response = await fetch(button.dataset.url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': form.querySelector('input[name="_token"]')?.value ?? '',
                },
                body: JSON.stringify(requestBody),
            });
            const result = await response.json().catch(() => null);
            if (!response.ok || !result?.image) {
                const message = response.status === 429
                    ? 'För många bilder på kort tid. Vänta en minut och försök igen.'
                    : result?.message ?? failStatus;
                showGenerateImageStatus(message, 'bad');
                return;
            }

            const bytes = Uint8Array.from(atob(result.image), (character) => character.charCodeAt(0));
            const file = new File([bytes], result.filename, { type: result.mime_type });
            const transfer = new DataTransfer();
            transfer.items.add(file);
            imageInput.files = transfer.files;

            if (imageAltText) imageAltText.value = result.alt_text;
            if (imageDecorative) imageDecorative.checked = false;

            fillingGeneratedImage = kind === 'ai';
            foundPhotoCredit = kind === 'photo' ? (result.credit ?? null) : null;
            try {
                imageInput.dispatchEvent(new Event('change', { bubbles: true }));
            } finally {
                fillingGeneratedImage = false;
                foundPhotoCredit = null;
            }
            filled = true;
            showGenerateImageStatus(okStatus, 'ok');
        } catch {
            showGenerateImageStatus(`${failStatus} Kontrollera anslutningen och försök igen.`, 'bad');
        } finally {
            syncThumbnail();
            button.disabled = false;
            otherButtons.forEach((other) => { other.disabled = false; });
            button.removeAttribute('aria-busy');
            if (label) label.textContent = filled ? doneLabel : idleLabel;
        }
    };

    const imageRequestTitle = (action) => {
        syncFields();
        const titleText = (titleField?.value ?? title.textContent ?? '').trim();
        if (titleText === '') {
            showGenerateImageStatus(`Skriv en rubrik innan du ${action}.`, 'bad');
            return null;
        }
        return titleText;
    };

    findImageButton?.addEventListener('click', async () => {
        const titleText = imageRequestTitle('söker efter en bild');
        if (titleText === null) return;
        if (hasCurrentImage() && !window.confirm('Den nuvarande bilden ersätts av en fri bild. Vill du fortsätta?')) {
            return;
        }
        await fillImageFrom(findImageButton, {
            kind: 'photo',
            body: { title: titleText, query: findImageButton.dataset.searchQuery ?? '' },
            busyLabel: 'Söker bild…',
            busyStatus: 'Söker en fri bild hos Pexels och Pixabay…',
            okStatus: '✓ En fri bild visas under inledningen, med fotografens namn. Spara för att behålla den.',
            failStatus: 'Ingen bild kunde hämtas.',
            doneLabel: 'Hitta en annan fri bild',
        });
    });

    generateImageButton?.addEventListener('click', async () => {
        const titleText = imageRequestTitle('genererar en bild');
        if (titleText === null) return;
        // A second click must not silently throw away the image the first one made.
        if (hasCurrentImage() && !window.confirm('Den nuvarande bilden ersätts av en ny AI-bild. Vill du fortsätta?')) {
            return;
        }
        const introduction = (body.querySelector('[data-block-type="introduction"] [data-editor-text]')?.textContent
            ?? body.textContent ?? '').trim().slice(0, 2000);
        await fillImageFrom(generateImageButton, {
            kind: 'ai',
            body: { title: titleText, introduction },
            busyLabel: 'Skapar bild…',
            busyStatus: 'Skapar bild… Det kan ta upp till en minut.',
            okStatus: '✓ Bilden är klar och visas under inledningen. Spara för att behålla den.',
            failStatus: 'Bilden kunde inte skapas.',
            doneLabel: 'Generera ny bild med AI',
        });
    });

    removeImageButton?.addEventListener('click', () => {
        const imageBlock = body.querySelector('[data-block-type="image"]');
        const preview = form.querySelector('[data-legacy-image-preview]');
        if (imageBlock) imageBlock.remove();
        if (preview) preview.remove();
        if (String(form.dataset.originalImageId || '') !== '') removeImageField.value = '1';
        if (imageInput) imageInput.value = '';
        if (aiGeneratedField) aiGeneratedField.value = '0';
        if (aiImageBadge) aiImageBadge.hidden = true;
        setPhotoCredit(null);
        syncImageAltRequirement();
        syncRemoveImageButton();
        syncThumbnail();
        setDirty();
        updateBlockControls();
        syncFields();
    });

    form.addEventListener('submit', () => {
        syncFields();
        submitting = true;
        if (saveState) saveState.textContent = 'Sparar…';
    });

    // Cmd/Ctrl+S saves through the plain save button ("Spara utkast" / "Spara ändringar"), so it never publishes.
    // Ignored while a dialog is open or a save is already on its way.
    document.addEventListener('keydown', (event) => {
        if (event.key.toLowerCase() !== 's' || !(event.metaKey || event.ctrlKey) || event.altKey || event.shiftKey) return;
        const saveButton = form.querySelector('[data-save-article]');
        if (!saveButton) return;
        event.preventDefault();
        if (submitting || document.querySelector('dialog[open]')) return;
        form.requestSubmit(saveButton);
    });

    // A confirmed deletion leaves the editor on purpose, so it skips the unsaved-changes warning.
    document.addEventListener('submit', (event) => {
        if (event.target instanceof HTMLFormElement && event.target.matches('[data-leaves-editor]')) submitting = true;
    });

    window.addEventListener('beforeunload', (event) => {
        if (dirty && !submitting) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    if (legacyMode) {
        installLegacyListControls();
        body.querySelectorAll('p, h2, h3').forEach((block) => { block.contentEditable = 'true'; block.spellcheck = true; });
    }
    body.querySelectorAll('[data-editor-block]').forEach((wrapper) => {
        const listItems = wrapper.querySelectorAll('li');
        listItems.forEach((item) => { if (!item.dataset.listItemId) item.dataset.listItemId = newId(); });
    });
    syncListItemEditing();
    updateBlockControls();
    syncFields();
});

// Links with data-open-dialog open that <dialog> when the page has one; otherwise they stay normal links.
document.addEventListener('click', (event) => {
    const closer = event.target instanceof Element ? event.target.closest('[data-close-dialog]') : null;
    if (closer) {
        event.preventDefault();
        closer.closest('dialog')?.close();
        return;
    }

    const opener = event.target.closest('[data-open-dialog]');
    const dialog = opener && document.getElementById(opener.dataset.openDialog);

    if (dialog instanceof HTMLDialogElement) {
        event.preventDefault();
        dialog.showModal();
    }
});

// A slow submit (e.g. fetching a feed) shows data-pending-text and blocks a second click until the page reloads.
document.addEventListener('submit', (event) => {
    const button = event.submitter;

    if (button?.dataset.pendingText) {
        button.disabled = true;
        button.textContent = button.dataset.pendingText;
    }
});

document.querySelectorAll('dialog').forEach((dialog) => {
    // The content sits in an inner wrapper, so a click whose target is the dialog itself landed on the backdrop.
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog || event.target.closest('[data-close-dialog]')) {
            dialog.close();
        }
    });

    // Reopens a modal after a failed submit so its validation errors are visible.
    if (dialog.hasAttribute('data-open-on-load')) {
        dialog.showModal();
    }
});

// Suggests a domain from the name ("Dagens Budbärare" -> dagensbudbarare.se) until the domain is edited by hand.
document.querySelectorAll('form').forEach((form) => {
    const source = form.querySelector('[data-domain-source]');
    const target = form.querySelector('[data-domain-target]');

    if (!source || !target) {
        return;
    }

    // A prefilled value (e.g. old input after an error) counts as the user's own choice.
    let edited = target.value !== '';

    target.addEventListener('input', () => {
        edited = true;
    });

    source.addEventListener('input', () => {
        if (edited) {
            return;
        }

        // NFD splits å/ä/ö into a base letter plus a mark, so removing the marks leaves a/a/o.
        const slug = source.value
            .normalize('NFD')
            .replace(/[̀-ͯ]/g, '')
            .toLowerCase()
            .replace(/[^a-z0-9]/g, '');

        target.value = slug ? `${slug}.se` : '';
    });
});

// Dator/Mobil in the builder preview: desktop is drawn 1240 px wide and mobile 390 px, each scaled down to fit the pane on any
// screen, so the preview never spills sideways.
const previewPane = document.querySelector('[data-preview-pane]');
const previewDevices = document.querySelector('[data-preview-devices]');
const previewFrame = document.querySelector('[data-preview-frame]');
const previewIframe = previewFrame?.querySelector('iframe');

const DEVICES = {
    desktop: { width: 1240 },
    mobile: { width: 390 },
};

if (previewPane && previewDevices) {
    const buttons = previewDevices.querySelectorAll('[data-preview-device]');

    // sessionStorage keeps the choice across the reload on save and tab change; it can throw (e.g. blocked storage), so desktop is the fallback.
    let device = 'desktop';
    try {
        device = sessionStorage.getItem('preview-device') === 'mobile' ? 'mobile' : 'desktop';
    } catch {}

    const render = () => {
        const current = DEVICES[device];
        // clientWidth includes the pane's padding, which changes with the screen size.
        const style = getComputedStyle(previewPane);
        const available = previewPane.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
        const scale = Math.min(1, Math.max(0.1, available / current.width));

        // transform shrinks only the look, so the iframe keeps a 1240 px viewport; the frame gets the scaled size and clips the rest.
        previewFrame.style.width = `${current.width * scale}px`;
        previewIframe.style.width = `${current.width}px`;
        previewIframe.style.height = `${previewFrame.clientHeight / scale}px`;
        previewIframe.style.transform = `scale(${scale})`;

        buttons.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.previewDevice === device)));
    };

    buttons.forEach((button) => {
        button.addEventListener('click', () => {
            device = button.dataset.previewDevice;
            try {
                sessionStorage.setItem('preview-device', device);
            } catch {}
            render();
        });
    });

    new ResizeObserver(render).observe(previewPane);
    previewDevices.hidden = false;
}

// Live preview without saving: the typed name and the picked theme are copied into the iframe (same origin).
// Without JS the iframe simply shows the saved values.
if (previewIframe) {
    const nameInput = document.querySelector('[data-live-name-source]');
    const themeRadios = document.querySelectorAll('input[type="radio"][name="theme"]');

    const sync = () => {
        const doc = previewIframe.contentDocument;

        // Before the iframe has loaded this is an empty document; the load listener below runs sync again.
        if (!doc?.documentElement) {
            return;
        }

        if (nameInput) {
            doc.querySelectorAll('[data-live-name]').forEach((element) => {
                // The iframe was rendered with the saved name, so the first text seen is kept as the fallback for an empty field.
                element.dataset.savedName ??= element.textContent;
                element.textContent = nameInput.value.trim() === '' ? element.dataset.savedName : nameInput.value;
            });
        }

        // Only the attribute changes; the colors come from the [data-theme] rules in app.css, which the iframe loads for every theme.
        const checked = [...themeRadios].find((radio) => radio.checked);
        if (checked) {
            doc.documentElement.dataset.theme = checked.value;
        }
    };

    // Links to other sites (sources, customer links) open in a new tab: most sites refuse to be shown in a frame
    // ("refused to connect"). Links within the magazine preview stay in the frame.
    const openExternalLinksOutside = () => {
        const doc = previewIframe.contentDocument;
        if (!doc?.documentElement || doc.documentElement.dataset.externalLinksHandled) {
            return;
        }
        doc.documentElement.dataset.externalLinksHandled = '1';
        doc.addEventListener('click', (event) => {
            // The target belongs to the iframe's window, so check against that window's Element, not ours.
            const link = event.target instanceof (doc.defaultView?.Element ?? Element) ? event.target.closest('a[href]') : null;
            if (!link || event.defaultPrevented) return;

            const url = new URL(link.getAttribute('href'), doc.baseURI);
            if (!['http:', 'https:'].includes(url.protocol) || url.origin === window.location.origin) return;

            event.preventDefault();
            window.open(url.href, '_blank', 'noopener,noreferrer');
        });
    };

    // Also covers unsaved values that are already in the form, e.g. old input after a validation error.
    previewIframe.addEventListener('load', sync);
    previewIframe.addEventListener('load', openExternalLinksOutside);
    openExternalLinksOutside();
    nameInput?.addEventListener('input', sync);
    themeRadios.forEach((radio) => radio.addEventListener('change', sync));
    sync();
}

// Admin color mode: switch in place and save in the background, so unsaved fields (e.g. in the builder) survive.
// Only pages rendered by layouts.admin have the switch; the preview iframe and the magazines load this file too
// but have no switch, so nothing here runs there.
const modeForms = document.querySelectorAll('[data-studio-mode-form]');

if (modeForms.length > 0) {
    // Shows the page in the given mode and marks that mode's button as pressed in every switch.
    const applyMode = (mode) => {
        if (mode === 'light') {
            document.documentElement.dataset.studioMode = 'light';
        } else {
            delete document.documentElement.dataset.studioMode;
        }

        document.querySelectorAll('[data-studio-mode-option]').forEach((button) => {
            button.setAttribute('aria-pressed', button.value === mode ? 'true' : 'false');
        });
    };

    const showModeError = () => {
        const notice = document.createElement('div');
        notice.setAttribute('role', 'alert');
        notice.className = 'fixed top-4 right-4 left-4 z-50 mx-auto max-w-md rounded-lg border border-studio-bad/40 bg-studio-bad-bg p-3 text-sm text-studio-bad shadow-xl';
        notice.textContent = 'Valet kunde inte sparas. Läget gäller tills sidan laddas om.';
        document.body.append(notice);
        setTimeout(() => notice.remove(), 6000);
    };

    document.addEventListener('submit', async (event) => {
        const form = event.target instanceof HTMLFormElement ? event.target : null;
        if (!form?.matches('[data-studio-mode-form]')) {
            return;
        }

        // The pressed button carries the mode. Without a known mode the form posts the normal way.
        const mode = event.submitter?.value;
        if (mode !== 'light' && mode !== 'dark') {
            return;
        }

        event.preventDefault();
        // FormData leaves out the submitting button, so its value is added by hand.
        const body = new FormData(form);
        body.set('mode', mode);
        applyMode(mode);

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body,
            });

            if (!response.ok) {
                showModeError();
            }
        } catch {
            showModeError();
        }
    });
}

// Sidebar groups start closed; the count-and-arrow button opens and closes the list, and an opened group is
// remembered in this browser only. Blocked storage leaves every group closed.
document.querySelectorAll('[data-nav-group]').forEach((group) => {
    const toggle = group.querySelector('[data-nav-toggle]');
    const panel = group.querySelector('[data-nav-panel]');
    if (!toggle || !panel) {
        return;
    }

    const key = `pressverket.nav.${group.dataset.navGroup}`;
    const setOpen = (open) => {
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        panel.hidden = !open;
    };

    try {
        if (window.localStorage.getItem(key) === 'open') {
            setOpen(true);
        }
    } catch {
        // Storage unavailable: keep the server's closed state.
    }

    toggle.addEventListener('click', () => {
        const open = toggle.getAttribute('aria-expanded') !== 'true';
        setOpen(open);

        try {
            if (open) {
                window.localStorage.setItem(key, 'open');
            } else {
                window.localStorage.removeItem(key);
            }
        } catch {
            // Storage unavailable: the choice only lasts for this page.
        }
    });
});

// Below lg the sidebar sits above the content. Fold its menu behind the "Meny" button so pages start near the top;
// from lg the button and the fold are hidden by CSS. Without JS the button stays hidden and the menu stays open.
const sidebarToggle = document.querySelector('[data-sidebar-toggle]');
const sidebarMenu = document.querySelector('[data-sidebar-menu]');
if (sidebarToggle && sidebarMenu) {
    const setSidebarOpen = (open) => {
        sidebarToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        sidebarMenu.toggleAttribute('data-collapsed', !open);
    };
    setSidebarOpen(false);
    sidebarToggle.hidden = false;
    sidebarToggle.addEventListener('click', () => {
        setSidebarOpen(sidebarToggle.getAttribute('aria-expanded') !== 'true');
    });
}

// × on status and warning messages in the admin.
document.querySelectorAll('[data-flash]').forEach((flash) => {
    const close = flash.querySelector('[data-flash-close]');
    if (!close) return;
    close.hidden = false;
    close.addEventListener('click', () => flash.remove());
});

// "Kopiera länk" in the share links under an article (resources/views/components/share-links.blade.php). Hidden in
// the HTML, so it only appears where the clipboard can be used.
if (navigator.clipboard) {
    document.querySelectorAll('[data-copy-link-item]').forEach((item) => {
        item.hidden = false;
    });

    document.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-copy-link]');
        if (!button) {
            return;
        }

        const section = button.closest('[data-share-links]');
        const label = button.querySelector('[data-copy-link-label]');
        const status = section?.querySelector('[data-copy-link-status]');

        try {
            await navigator.clipboard.writeText(button.dataset.copyLink);
            label.textContent = 'Länken är kopierad';
        } catch {
            label.textContent = 'Kunde inte kopiera';
        }
        if (status) {
            status.textContent = label.textContent;
        }

        clearTimeout(button.copyLinkTimer);
        button.copyLinkTimer = setTimeout(() => {
            label.textContent = 'Kopiera länk';
        }, 2500);
    });
}
