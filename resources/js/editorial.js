const editor = document.querySelector('#rich-editor');

if (editor) {
    const form = document.querySelector('#article-form');
    const contentInput = document.querySelector('#content-input');
    const arrayFields = document.querySelector('#array-fields');

    const insertNode = (node) => {
        const selection = window.getSelection();
        if (!selection || selection.rangeCount === 0) {
            editor.append(node);
            return;
        }

        const range = selection.getRangeAt(0);
        range.deleteContents();
        range.insertNode(node);
        range.setStartAfter(node);
        range.collapse(true);
        selection.removeAllRanges();
        selection.addRange(range);
    };

    const safeMediaUrl = (value) => {
        const url = value.trim();
        if (/^\/editorial\/media\/\d+\/file$/.test(url) || /^https?:\/\//i.test(url)) {
            return url;
        }

        return null;
    };

    const safeEmbedUrl = (value) => {
        let url;
        try {
            url = new URL(value.trim());
        } catch {
            return null;
        }

        if (url.protocol !== 'https:' || url.username || url.password) {
            return null;
        }

        const host = url.hostname.toLowerCase();
        let videoId = null;
        let embedUrl = null;

        if (['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be', 'youtube-nocookie.com', 'www.youtube-nocookie.com'].includes(host)) {
            const segments = url.pathname.split('/').filter(Boolean);
            videoId = host === 'youtu.be'
                ? segments[0]
                : url.pathname === '/watch'
                    ? url.searchParams.get('v')
                    : ['embed', 'shorts', 'live'].includes(segments[0])
                        ? segments[1]
                        : null;

            if (/^[A-Za-z0-9_-]{6,20}$/.test(videoId || '')) {
                embedUrl = `https://www.youtube-nocookie.com/embed/${videoId}`;
            }
        } else if (['vimeo.com', 'www.vimeo.com', 'player.vimeo.com'].includes(host)) {
            const segments = url.pathname.split('/').filter(Boolean);
            videoId = segments[segments.length - 1];
            if (segments.length === 2 && segments[0] === 'video') {
                videoId = segments[1];
            }

            if (/^[0-9]{1,20}$/.test(videoId || '')) {
                embedUrl = `https://player.vimeo.com/video/${videoId}`;
            }
        }

        return embedUrl;
    };

    document.querySelectorAll('[data-command]').forEach((button) => {
        button.addEventListener('click', () => {
            editor.focus();
            document.execCommand(button.dataset.command, false, button.dataset.value || null);
        });
    });

    document.querySelectorAll('[data-insert]').forEach((button) => {
        button.addEventListener('click', () => {
            editor.focus();

            if (button.dataset.insert === 'table') {
                const table = document.createElement('table');
                table.innerHTML = '<tbody><tr><th>Colonne 1</th><th>Colonne 2</th></tr><tr><td>Valeur</td><td>Valeur</td></tr></tbody>';
                insertNode(table);
            }

            if (button.dataset.insert === 'link') {
                const value = window.prompt('Adresse du lien (https://… ou chemin local)');
                if (!value) {
                    return;
                }

                const url = safeMediaUrl(value) || (value.startsWith('/') && !value.startsWith('//') ? value : null);
                if (!url) {
                    window.alert('Seuls les liens HTTP(S) ou les chemins locaux sont autorisés.');
                    return;
                }

                const link = document.createElement('a');
                link.href = url;
                link.textContent = window.getSelection()?.toString() || value;
                insertNode(link);
            }

            if (button.dataset.insert === 'image' || button.dataset.insert === 'video') {
                const value = window.prompt('Adresse du média (URL HTTP(S) ou choisissez un fichier dans la médiathèque)');
                if (!value) {
                    return;
                }
                const url = safeMediaUrl(value);
                if (!url) {
                    window.alert('Adresse non autorisée. Pour un fichier local, utilisez la médiathèque.');
                    return;
                }

                if (button.dataset.insert === 'image') {
                    const image = document.createElement('img');
                    image.src = url;
                    image.alt = window.prompt('Texte alternatif') || '';
                    insertNode(image);
                } else {
                    const video = document.createElement('video');
                    video.src = url;
                    video.controls = true;
                    video.preload = 'metadata';
                    insertNode(video);
                }
            }

            if (button.dataset.insert === 'embed') {
                const value = window.prompt('Collez une URL de vidéo YouTube ou Vimeo.');
                if (!value) {
                    return;
                }

                const url = safeEmbedUrl(value);
                if (!url) {
                    window.alert('Seules les URL vidéo HTTPS valides de YouTube et Vimeo sont autorisées.');
                    return;
                }

                const frame = document.createElement('iframe');
                frame.src = url;
                frame.title = 'Lecteur vidéo intégré';
                frame.width = '560';
                frame.height = '315';
                frame.allowFullscreen = true;
                frame.referrerPolicy = 'no-referrer';
                insertNode(frame);
            }

            if (button.dataset.insert === 'media') {
                const selectedMedia = document.querySelector('#media_ids option:checked');
                const url = safeMediaUrl(selectedMedia?.dataset.url || '');
                if (!selectedMedia || !url) {
                    window.alert('Choisissez d’abord un média de la médiathèque.');
                    return;
                }

                if (selectedMedia.dataset.mime.startsWith('video/')) {
                    const video = document.createElement('video');
                    video.src = url;
                    video.controls = true;
                    video.preload = 'metadata';
                    insertNode(video);
                } else if (selectedMedia.dataset.mime.startsWith('image/')) {
                    const image = document.createElement('img');
                    image.src = url;
                    image.alt = selectedMedia.textContent.trim();
                    insertNode(image);
                } else {
                    window.alert('Seules les images et vidéos peuvent être insérées dans le corps.');
                }
            }
        });
    });

    const sectionSelect = document.querySelector('#section_id');
    const categorySelect = document.querySelector('#category_id');
    const localeSelect = document.querySelector('#locale');
    const filterCategories = () => {
        categorySelect.querySelectorAll('option[data-section]').forEach((option) => {
            option.hidden = option.dataset.section !== sectionSelect.value;
            if (option.hidden && option.selected) {
                categorySelect.value = '';
            }
        });
    };
    sectionSelect?.addEventListener('change', filterCategories);
    filterCategories();
    const updateEditorDirection = () => {
        editor.dir = localeSelect.value === 'ar' ? 'rtl' : 'ltr';
        editor.lang = localeSelect.value;
    };
    localeSelect?.addEventListener('change', updateEditorDirection);
    updateEditorDirection();

    form?.addEventListener('submit', () => {
        contentInput.value = editor.innerHTML;
        arrayFields.replaceChildren();

        const addValues = (name, values) => {
            const valuesToSubmit = values.length === 0 ? [''] : values;
            valuesToSubmit.forEach((value) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = `${name}[]`;
                input.value = value;
                arrayFields.append(input);
            });
        };

        addValues('sources', document.querySelector('#source-list').value.split(/\r?\n/).map((value) => value.trim()).filter(Boolean));
        addValues('keywords', document.querySelector('#keyword-list').value.split(',').map((value) => value.trim()).filter(Boolean));
        addValues('media_ids', [...document.querySelectorAll('#media_ids option:checked')].map((option) => option.value));
        addValues('related_article_ids', [...document.querySelectorAll('#related_article_ids option:checked')].map((option) => option.value));
    });
}
