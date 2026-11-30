/**
 * Member registration form.
 *
 * Everything here is a convenience on top of a form that already works without
 * it: the server validates every field, normalises the Aadhaar and PAN, and
 * resolves "same as permanent" on its own. If this file fails to load, an
 * operator can still register a member — they just type the spacing themselves
 * and see the age only after saving.
 *
 * Inert unless [data-member-form] is on the page.
 */

const form = () => document.querySelector('[data-member-form]');

/* ------------------------------------------------------------------ */
/* Sections                                                            */
/* ------------------------------------------------------------------ */

/**
 * The rail, the expand/collapse-all buttons, and the "has content" dots.
 *
 * The dot is filled when a section holds any value, which is what makes a
 * six-section edit form navigable: an operator can see at a glance that KYC is
 * empty and the nominee is filled in, without opening either.
 */
function initSections(root) {
    const sections = [...root.querySelectorAll('[data-section-toggle]')].map((toggle) => ({
        toggle,
        id: toggle.dataset.sectionToggle,
        body: document.getElementById(toggle.dataset.sectionToggle),
    }));

    if (sections.length === 0) return;

    const collapseOf = (body) => window.bootstrap.Collapse.getOrCreateInstance(body, { toggle: false });

    root.querySelectorAll('[data-sections-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const open = button.dataset.sectionsToggle === 'open';
            sections.forEach(({ body }) => (open ? collapseOf(body).show() : collapseOf(body).hide()));
        });
    });

    root.querySelectorAll('[data-rail-target]').forEach((item) => {
        item.addEventListener('click', () => {
            const body = document.getElementById(item.dataset.railTarget);
            const toggle = root.querySelector(`[data-section-toggle="${item.dataset.railTarget}"]`);
            if (!body || !toggle) return;

            collapseOf(body).show();

            // Scroll after the collapse has started animating, so the target
            // is measured at something close to its final position.
            requestAnimationFrame(() => {
                toggle.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        });
    });

    /** Whether a section holds anything an operator has entered. */
    const hasContent = (body) => {
        const fields = body.querySelectorAll('input, select, textarea');

        return [...fields].some((field) => {
            if (field.type === 'hidden' || field.type === 'file') return false;
            if (field.type === 'checkbox') return field.checked;
            // Pre-filled defaults (joining date = today, status = active) are
            // not "content" an operator supplied, but they are harmless to
            // count and cheaper than maintaining a list of exceptions.
            return field.value !== '' && field.value !== null;
        });
    };

    const syncDots = () => {
        sections.forEach(({ id, body }) => {
            const dot = root.querySelector(`[data-rail-dot="${id}"]`);
            const railItem = root.querySelector(`[data-rail-target="${id}"]`);
            if (!dot || !body) return;

            dot.classList.toggle('is-filled', hasContent(body));
            railItem?.classList.toggle('is-open', body.classList.contains('show'));
        });
    };

    sections.forEach(({ body }) => {
        body.addEventListener('shown.bs.collapse', syncDots);
        body.addEventListener('hidden.bs.collapse', syncDots);
    });

    root.addEventListener('input', syncDots);
    root.addEventListener('change', syncDots);
    syncDots();

    // A section that came back from the server holding an error is already
    // open (the Blade decides that). This only puts the caret in the first
    // broken field, so the operator's next keystroke lands where it matters.
    root.querySelector('.is-invalid')?.focus?.();
}

/* ------------------------------------------------------------------ */
/* Identity: date of birth, age, salutation                            */
/* ------------------------------------------------------------------ */

function initIdentity(root) {
    const dob = root.querySelector('[data-dob]');
    const age = root.querySelector('[data-age]');
    const note = root.querySelector('[data-age-note]');
    const salutation = root.querySelector('[data-salutation]');
    const gender = root.querySelector('[data-gender]');

    if (dob && age) {
        const ageFrom = (value) => {
            const born = new Date(value);
            if (Number.isNaN(born.getTime())) return null;

            const today = new Date();
            let years = today.getFullYear() - born.getFullYear();
            const monthDiff = today.getMonth() - born.getMonth();

            if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < born.getDate())) {
                years -= 1;
            }

            return years >= 0 ? years : null;
        };

        const sync = () => {
            const derived = dob.value ? ageFrom(dob.value) : null;

            if (derived !== null) {
                age.value = derived;
                age.readOnly = true;
                age.classList.add('is-derived');
                if (note) {
                    note.textContent = `Age is worked out from the date of birth — currently ${derived}.`;
                }
            } else {
                age.readOnly = false;
                age.classList.remove('is-derived');
                if (note) {
                    note.textContent =
                        'Enter a date of birth and the age is worked out for you; leave it blank to record an approximate age instead.';
                }
            }
        };

        dob.addEventListener('change', sync);
        dob.addEventListener('input', sync);
        sync();
    }

    // The honorific pre-fills the gender, and only while gender is still
    // blank. Never overwrites a choice the operator has already made, and
    // "Dr." implies nothing so it fills nothing.
    if (salutation && gender) {
        const implied = { 'Mr.': 'male', 'Mrs.': 'female', 'Ms.': 'female' };

        salutation.addEventListener('change', () => {
            if (gender.value !== '') return;

            const guess = implied[salutation.value];
            if (guess) gender.value = guess;
        });
    }
}

/* ------------------------------------------------------------------ */
/* Mobile numbers                                                      */
/* ------------------------------------------------------------------ */

/**
 * Ten digits, counted out loud.
 *
 * The counter is the whole point: ten digits typed from memory is exactly the
 * length at which people lose count, and "7/10" answers the question without
 * them having to. It turns green on the tenth digit so a correct number reads
 * as finished rather than merely long.
 *
 * Pasting is handled by the same path as typing — a number copied out of
 * WhatsApp as "+91 98765 43210" is reduced to its ten digits here, and reduced
 * again on the server, which is the copy that counts.
 */
function initMobiles(root) {
    root.querySelectorAll('[data-mobile]').forEach((field) => {
        const counter = field.parentElement?.querySelector('[data-mobile-count]');

        const clean = (value) => {
            const digits = String(value).replace(/\D/g, '');

            // Drop a country code the operator pasted along with the number,
            // rather than keeping its first ten digits — which would store
            // "919876543" and look like a valid number.
            if (digits.length > 10 && digits.startsWith('91')) return digits.slice(2, 12);
            if (digits.length > 10 && digits.startsWith('0')) return digits.slice(1, 11);

            return digits.slice(0, 10);
        };

        const count = () => {
            if (!counter) return;

            const length = field.value.replace(/\D/g, '').length;

            counter.textContent = `${length}/10`;
            counter.classList.toggle('is-complete', length === 10);
            counter.classList.toggle('is-over', length > 10);
        };

        field.addEventListener('input', () => {
            const next = clean(field.value);
            if (next !== field.value) field.value = next;
            count();
        });

        field.addEventListener('paste', () => {
            setTimeout(() => {
                field.value = clean(field.value);
                count();
            }, 0);
        });

        // On load the value is only COUNTED, never rewritten.
        //
        // A record entered before the ten-digit rule can hold something longer
        // — this application has one. Trimming it here would silently turn a
        // wrong number into a different wrong number that looks right, and the
        // next unrelated save would store it. Showing it as it is, over the
        // limit and in red, leaves the correction where it belongs: with the
        // operator, who can see what is actually on file.
        count();
    });
}

/* ------------------------------------------------------------------ */
/* KYC number formatting                                               */
/* ------------------------------------------------------------------ */

function initKycFields(root) {
    const aadhaar = root.querySelector('[data-aadhaar]');

    if (aadhaar) {
        // Grouped in fours as it is typed, because that is how the number is
        // printed on the card the operator is copying from. The server strips
        // the spacing again, so what is stored stays 12 plain digits.
        aadhaar.addEventListener('input', () => {
            const caretAtEnd = aadhaar.selectionStart === aadhaar.value.length;
            const digits = aadhaar.value.replace(/\D/g, '').slice(0, 12);
            aadhaar.value = digits.replace(/(.{4})/g, '$1 ').trim();

            if (caretAtEnd) {
                aadhaar.setSelectionRange(aadhaar.value.length, aadhaar.value.length);
            }
        });
    }

    const pan = root.querySelector('[data-pan]');

    if (pan) {
        pan.addEventListener('input', () => {
            pan.value = pan.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 10);
        });
    }

    // PIN codes and any other digits-only box.
    root.querySelectorAll('[data-digits]').forEach((field) => {
        const max = Number(field.dataset.digits) || 6;

        field.addEventListener('input', () => {
            field.value = field.value.replace(/\D/g, '').slice(0, max);
        });
    });
}

/* ------------------------------------------------------------------ */
/* Address: "same as permanent"                                        */
/* ------------------------------------------------------------------ */

function initAddress(root) {
    const toggle = root.querySelector('[data-same-as-permanent]');
    const block = root.querySelector('[data-current-block]');
    if (!toggle || !block) return;

    const fields = block.querySelector('[data-current-fields]');
    const mirror = block.querySelector('[data-current-mirror]');
    const mirrorText = block.querySelector('[data-mirror-text]');

    const permanent = () => ({
        line: root.querySelector('[data-perm="address"]')?.value.trim() ?? '',
        city: root.querySelector('[data-perm="permanent_city"]')?.value.trim() ?? '',
        state: root.querySelector('[data-perm="permanent_state"]')?.value.trim() ?? '',
        pincode: root.querySelector('[data-perm="permanent_pincode"]')?.value.trim() ?? '',
    });

    const describe = () => {
        const { line, city, state, pincode } = permanent();
        const parts = [line, city, [state, pincode].filter(Boolean).join(' ')].filter(Boolean);

        return parts.length ? parts.join(', ') : 'nothing entered yet';
    };

    const sync = () => {
        const same = toggle.checked;

        fields?.classList.toggle('d-none', same);
        mirror?.classList.toggle('d-none', !same);

        if (same && mirrorText) mirrorText.textContent = describe();

        // Disabled inputs are not submitted, which is exactly what is wanted:
        // the server stores the flag and clears the current_* columns, so
        // posting stale values would only invite them to be saved by a future
        // change to that logic.
        fields?.querySelectorAll('input, select, textarea').forEach((field) => {
            field.disabled = same;
        });
    };

    toggle.addEventListener('change', sync);

    // Keep the mirrored text current while the permanent address is typed.
    root.querySelectorAll('[data-perm]').forEach((field) => {
        field.addEventListener('input', () => {
            if (toggle.checked && mirrorText) mirrorText.textContent = describe();
        });
        field.addEventListener('change', () => {
            if (toggle.checked && mirrorText) mirrorText.textContent = describe();
        });
    });

    sync();
}

/* ------------------------------------------------------------------ */
/* Nominee: the "Other" relationship                                   */
/* ------------------------------------------------------------------ */

/**
 * Reveal the free-text box for "Other", and put the caret in it.
 *
 * The operator chose Other because they had something specific to type, so the
 * next keystroke should land in the box without another click. The value is
 * cleared when they pick a listed relationship instead — the server clears the
 * column too, and leaving stale text in a hidden field would mean the screen
 * and the database disagreed until the next save.
 */
function initNomineeRelation(root) {
    const select = root.querySelector('[data-nominee-relation]');
    const wrap = root.querySelector('[data-nominee-other-wrap]');
    const input = root.querySelector('[data-nominee-other]');

    if (!select || !wrap || !input) return;

    const otherValue = select.dataset.otherValue || 'other';

    select.addEventListener('change', () => {
        const isOther = select.value === otherValue;

        wrap.classList.toggle('d-none', !isOther);

        if (isOther) {
            input.focus();
        } else {
            input.value = '';
            input.classList.remove('is-invalid');
        }
    });
}

/* ------------------------------------------------------------------ */
/* Document uploads: preview before saving                             */
/* ------------------------------------------------------------------ */

function initUploads(root) {
    root.querySelectorAll('[data-upload]').forEach((widget) => {
        const input = widget.querySelector('[data-upload-input]');
        const drop = widget.querySelector('[data-upload-drop]');
        const idle = widget.querySelector('[data-upload-idle]');
        const shell = widget.querySelector('[data-upload-shell]');
        const preview = widget.querySelector('[data-upload-preview]');
        const filename = widget.querySelector('[data-upload-filename]');
        const filesize = widget.querySelector('[data-upload-filesize]');
        const clear = widget.querySelector('[data-upload-clear]');
        const remove = widget.querySelector('[data-upload-remove]');

        if (!input) return;

        const maxKb = Number(widget.dataset.maxKb) || 0;
        const maxLabel = widget.dataset.maxLabel || '';
        const maxDimension = Number(widget.dataset.maxDimension) || 2000;

        let objectUrl = null;

        const releasePreview = () => {
            if (objectUrl) {
                URL.revokeObjectURL(objectUrl);
                objectUrl = null;
            }
        };

        function reset() {
            releasePreview();
            input.value = '';
            preview.classList.add('d-none');
            preview.removeAttribute('src');
            filename.textContent = '';
            filesize.textContent = '';
            shell.classList.add('d-none');
            idle.classList.remove('d-none');
            drop.classList.remove('is-busy');
        }

        const render = (file, note) => {
            releasePreview();

            objectUrl = URL.createObjectURL(file);
            preview.src = objectUrl;
            preview.classList.remove('d-none');

            filename.textContent = file.name;
            filesize.textContent = note;

            idle.classList.add('d-none');
            shell.classList.remove('d-none');
            drop.classList.remove('is-busy');

            // Choosing a file cancels a pending removal — the operator plainly
            // wants this document, not no document.
            if (remove) remove.value = '0';
        };

        /**
         * Take the chosen file, shrink it, and put the small one back into the
         * input so THAT is what gets uploaded.
         *
         * This is what stops "the scan failed to upload". A phone photo of an
         * Aadhaar card is 3–8 MB and PHP's upload_max_filesize is 2 MB on a
         * default install, so the file was being discarded before the
         * application ever saw it.
         */
        const accept = async (file) => {
            // Scans are images only, so there is always something to show. A
            // file that is not an image is rejected here rather than previewed
            // as a placeholder — the operator should find out now, not on save.
            if (!file.type.startsWith('image/')) {
                reset();
                window.App?.notify?.('Only photos and images can be uploaded here.', 'danger');

                return;
            }

            drop.classList.add('is-busy');

            const prepared = await window.App.prepareImage(file, { maxDimension });
            const shrunk = prepared !== file;

            // Belt and braces: a browser that could not re-encode still has a
            // file the server may refuse, and being told now beats a lost form.
            if (maxKb > 0 && prepared.size / 1024 > maxKb) {
                reset();
                window.App?.notify?.(
                    `That image is ${(prepared.size / 1024 / 1024).toFixed(1)} MB and this server accepts up to ${maxLabel}. Try a smaller photo.`,
                    'danger',
                );

                return;
            }

            window.App.setInputFile(input, prepared);

            const size = `${(prepared.size / 1024).toFixed(0)} KB`;

            render(
                prepared,
                shrunk
                    ? `${size} · shrunk from ${(file.size / 1024 / 1024).toFixed(1)} MB`
                    : `${size} · saved as WebP`,
            );
        };

        input.addEventListener('change', () => {
            const file = input.files?.[0];
            if (file) accept(file);
            else reset();
        });

        clear?.addEventListener('click', (event) => {
            event.stopPropagation();
            reset();
            // Says out loud that the STORED file should go too. Without this a
            // cleared widget would only mean "upload nothing new".
            if (remove) remove.value = '1';
        });

        // Drag and drop onto the tile.
        ['dragenter', 'dragover'].forEach((type) => {
            drop?.addEventListener(type, (event) => {
                event.preventDefault();
                drop.classList.add('is-dragging');
            });
        });

        ['dragleave', 'drop'].forEach((type) => {
            drop?.addEventListener(type, () => drop.classList.remove('is-dragging'));
        });

        drop?.addEventListener('drop', (event) => {
            event.preventDefault();

            const file = event.dataTransfer?.files?.[0];
            if (file) accept(file);
        });
    });
}

/* ------------------------------------------------------------------ */
/* Passport photo: choose, crop, preview                               */
/* ------------------------------------------------------------------ */

function initPhoto(root) {
    const widget = root.querySelector('[data-photo]');
    const dialogEl = document.querySelector('[data-cropper]');
    if (!widget || !dialogEl) return;

    const input = widget.querySelector('[data-photo-input]');
    const preview = widget.querySelector('[data-photo-preview]');
    const empty = widget.querySelector('[data-photo-empty]');
    const chooseBtn = widget.querySelector('[data-photo-choose]');
    const recropBtn = widget.querySelector('[data-photo-recrop]');
    const clearBtn = widget.querySelector('[data-photo-clear]');
    const removeFlag = widget.querySelector('[data-photo-remove]');

    const canvas = dialogEl.querySelector('[data-cropper-canvas]');
    const stage = dialogEl.querySelector('[data-cropper-stage]');
    const zoom = dialogEl.querySelector('[data-cropper-zoom]');
    const resetBtn = dialogEl.querySelector('[data-cropper-reset]');
    const applyBtn = dialogEl.querySelector('[data-cropper-apply]');

    const aspectW = Number(widget.dataset.aspectW) || 35;
    const aspectH = Number(widget.dataset.aspectH) || 45;
    const outputWidth = Number(widget.dataset.outputWidth) || 700;

    const modal = window.bootstrap.Modal.getOrCreateInstance(dialogEl);
    const ctx = canvas.getContext('2d');

    /** The image being cropped, and where the operator has dragged it to. */
    const state = { image: null, scale: 1, minScale: 1, offsetX: 0, offsetY: 0, source: null };

    /** The crop window, in canvas pixels — always the configured ratio. */
    const cropRect = () => {
        const margin = 24;
        const availableW = canvas.width - margin * 2;
        const availableH = canvas.height - margin * 2;

        let w = availableW;
        let h = (w * aspectH) / aspectW;

        if (h > availableH) {
            h = availableH;
            w = (h * aspectW) / aspectH;
        }

        return { x: (canvas.width - w) / 2, y: (canvas.height - h) / 2, w, h };
    };

    const clampOffsets = () => {
        const crop = cropRect();
        const drawW = state.image.width * state.scale;
        const drawH = state.image.height * state.scale;

        // The image must always cover the crop window; otherwise the saved
        // photo would have blank edges the operator never saw as blank.
        const minX = crop.x + crop.w - drawW;
        const maxX = crop.x;
        const minY = crop.y + crop.h - drawH;
        const maxY = crop.y;

        state.offsetX = Math.min(maxX, Math.max(minX, state.offsetX));
        state.offsetY = Math.min(maxY, Math.max(minY, state.offsetY));
    };

    const draw = () => {
        if (!state.image) return;

        clampOffsets();

        const crop = cropRect();

        ctx.clearRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(
            state.image,
            state.offsetX,
            state.offsetY,
            state.image.width * state.scale,
            state.image.height * state.scale,
        );

        // Everything outside the crop window is dimmed, so what is kept and
        // what is discarded are never ambiguous.
        ctx.save();
        ctx.fillStyle = 'rgba(15, 26, 40, 0.55)';
        ctx.beginPath();
        ctx.rect(0, 0, canvas.width, canvas.height);
        ctx.rect(crop.x, crop.y, crop.w, crop.h);
        ctx.fill('evenodd');
        ctx.restore();

        ctx.save();
        ctx.strokeStyle = '#ffffff';
        ctx.lineWidth = 2;
        ctx.strokeRect(crop.x, crop.y, crop.w, crop.h);

        // Thirds, the framing guide every camera shows.
        ctx.strokeStyle = 'rgba(255,255,255,0.35)';
        ctx.lineWidth = 1;
        for (let i = 1; i < 3; i += 1) {
            ctx.beginPath();
            ctx.moveTo(crop.x + (crop.w / 3) * i, crop.y);
            ctx.lineTo(crop.x + (crop.w / 3) * i, crop.y + crop.h);
            ctx.moveTo(crop.x, crop.y + (crop.h / 3) * i);
            ctx.lineTo(crop.x + crop.w, crop.y + (crop.h / 3) * i);
            ctx.stroke();
        }
        ctx.restore();
    };

    /** Size the canvas to the dialog, then fit the image inside the crop box. */
    const fit = () => {
        const width = stage.clientWidth || 640;
        canvas.width = width;
        canvas.height = Math.round(width * 0.62);

        const crop = cropRect();

        // The smallest scale that still covers the crop window: the natural
        // starting point, and the floor the zoom slider works up from.
        state.minScale = Math.max(crop.w / state.image.width, crop.h / state.image.height);
        state.scale = state.minScale;

        state.offsetX = crop.x + (crop.w - state.image.width * state.scale) / 2;
        state.offsetY = crop.y + (crop.h - state.image.height * state.scale) / 2;

        zoom.min = '1';
        zoom.max = '4';
        zoom.value = '1';

        draw();
    };

    const openWith = (source, release = null) => {
        const image = new Image();

        image.onload = () => {
            state.image = image;
            state.source = source;
            modal.show();
            // The stage has no width until the modal is on screen, so the fit
            // waits for Bootstrap to say it is shown.
        };

        image.onerror = () => {
            release?.();
            window.App?.notify?.('That file could not be read as an image.', 'danger');
        };

        image.src = source;
    };

    dialogEl.addEventListener('shown.bs.modal', () => {
        if (state.image) fit();
    });

    // --- Panning ---------------------------------------------------
    let dragging = false;
    let lastX = 0;
    let lastY = 0;

    const pointerDown = (event) => {
        dragging = true;
        lastX = event.clientX;
        lastY = event.clientY;
        canvas.setPointerCapture?.(event.pointerId);
    };

    const pointerMove = (event) => {
        if (!dragging) return;
        state.offsetX += event.clientX - lastX;
        state.offsetY += event.clientY - lastY;
        lastX = event.clientX;
        lastY = event.clientY;
        draw();
    };

    const pointerUp = (event) => {
        dragging = false;
        canvas.releasePointerCapture?.(event.pointerId);
    };

    canvas.addEventListener('pointerdown', pointerDown);
    canvas.addEventListener('pointermove', pointerMove);
    canvas.addEventListener('pointerup', pointerUp);
    canvas.addEventListener('pointercancel', pointerUp);

    // --- Zooming ---------------------------------------------------
    /** Zoom about the centre of the crop window, so the face stays framed. */
    const applyZoom = (multiplier) => {
        if (!state.image) return;

        const crop = cropRect();
        const centreX = crop.x + crop.w / 2;
        const centreY = crop.y + crop.h / 2;

        const previous = state.scale;
        state.scale = state.minScale * multiplier;

        const ratio = state.scale / previous;
        state.offsetX = centreX - (centreX - state.offsetX) * ratio;
        state.offsetY = centreY - (centreY - state.offsetY) * ratio;

        draw();
    };

    zoom.addEventListener('input', () => applyZoom(Number(zoom.value)));

    canvas.addEventListener(
        'wheel',
        (event) => {
            if (!state.image) return;
            event.preventDefault();

            const next = Math.min(4, Math.max(1, Number(zoom.value) + (event.deltaY < 0 ? 0.1 : -0.1)));
            zoom.value = String(next);
            applyZoom(next);
        },
        { passive: false },
    );

    resetBtn.addEventListener('click', () => fit());

    // --- Applying ---------------------------------------------------
    applyBtn.addEventListener('click', () => {
        if (!state.image) return;

        const crop = cropRect();

        const output = document.createElement('canvas');
        output.width = outputWidth;
        output.height = Math.round((outputWidth * aspectH) / aspectW);

        const outCtx = output.getContext('2d');
        outCtx.fillStyle = '#ffffff';
        outCtx.fillRect(0, 0, output.width, output.height);

        // Map the crop window back onto the source image.
        const sx = (crop.x - state.offsetX) / state.scale;
        const sy = (crop.y - state.offsetY) / state.scale;
        const sw = crop.w / state.scale;
        const sh = crop.h / state.scale;

        outCtx.drawImage(state.image, sx, sy, sw, sh, 0, 0, output.width, output.height);

        output.toBlob(
            (blob) => {
                if (!blob) return;

                // The cropped image REPLACES whatever the operator picked, so
                // the upload is exactly what they just approved — and it goes
                // up as WebP, the one format this application stores.
                const file = new File([blob], 'passport-photo.webp', { type: 'image/webp' });
                const transfer = new DataTransfer();
                transfer.items.add(file);
                input.files = transfer.files;

                preview.src = output.toDataURL('image/webp', 0.92);
                preview.classList.remove('d-none');
                empty.classList.add('d-none');
                recropBtn.classList.remove('d-none');
                clearBtn.classList.remove('d-none');
                chooseBtn.innerHTML = '<i class="bi bi-upload me-1"></i>Replace';

                if (removeFlag) removeFlag.value = '0';

                modal.hide();
            },
            'image/webp',
            0.92,
        );
    });

    // --- Widget buttons ---------------------------------------------
    // A hidden <input type=file> that is only ever opened by this button, so
    // the operator always lands in the crop dialog rather than uploading a
    // full-frame phone photo by accident.
    const picker = document.createElement('input');
    picker.type = 'file';
    picker.accept = 'image/*';

    picker.addEventListener('change', () => {
        const file = picker.files?.[0];
        if (!file) return;

        // An object URL rather than a base64 data URL: a phone photo read as
        // base64 is an 11 MB string held in memory for no reason, and the
        // canvas is happy with either.
        const url = URL.createObjectURL(file);
        openWith(url, () => URL.revokeObjectURL(url));

        // Cleared so choosing the same file twice still fires a change event.
        picker.value = '';
    });

    chooseBtn.addEventListener('click', () => picker.click());

    // Re-cropping a photo that is already on the server reads it back through
    // the authenticated media route. Same-origin, so the canvas stays clean
    // and toBlob() is allowed.
    recropBtn?.addEventListener('click', () => {
        if (preview.src) openWith(preview.src);
    });

    clearBtn?.addEventListener('click', () => {
        input.value = '';
        preview.removeAttribute('src');
        preview.classList.add('d-none');
        empty.classList.remove('d-none');
        recropBtn.classList.add('d-none');
        clearBtn.classList.add('d-none');
        chooseBtn.innerHTML = '<i class="bi bi-upload me-1"></i>Upload';

        if (removeFlag) removeFlag.value = '1';
    });
}

/* ------------------------------------------------------------------ */
/* Submitting: check, then confirm                                     */
/* ------------------------------------------------------------------ */

/**
 * The same rules the server enforces, checked before the round trip.
 *
 * This is a courtesy, NOT the guard — StoreMemberRequest and
 * UpdateMemberRequest reject every one of these again, because a green tick in
 * the browser is one devtools click away from gone. What it buys is that an
 * operator who mistyped a PIN code finds out while their hands are still on
 * the field, rather than after a page reload.
 *
 * @returns {{field: HTMLElement, message: string}[]}
 */
function findProblems(root) {
    const problems = [];
    const at = (name) => root.querySelector(`[name="${name}"]`);

    const complain = (name, message) => {
        const field = at(name);
        if (field && !field.disabled) problems.push({ field, message });
    };

    const valueOf = (name) => (at(name)?.value ?? '').trim();

    // Required, and required for a reason: a member with no name or no way to
    // reach them is not a record anybody can use.
    if (valueOf('name') === '') complain('name', 'Enter the member’s full name.');
    if (valueOf('designation') === '') complain('designation', 'Choose a designation.');
    if (valueOf('joining_date') === '') complain('joining_date', 'Enter the joining date.');
    if (valueOf('status') === '') complain('status', 'Choose a status.');

    // Ten digits exactly — the counter in the box has been saying so.
    const mobile = valueOf('mobile');
    if (mobile.length !== 10) complain('mobile', 'The mobile number must be exactly 10 digits.');

    const alternate = valueOf('alternate_mobile');
    if (alternate !== '' && alternate.length !== 10) {
        complain('alternate_mobile', 'The alternate number must be exactly 10 digits.');
    } else if (alternate !== '' && alternate === mobile) {
        complain('alternate_mobile', 'The alternate number must differ from the main mobile number.');
    }

    const nomineeMobile = valueOf('nominee_mobile');
    if (nomineeMobile !== '' && nomineeMobile.length !== 10) {
        complain('nominee_mobile', 'The nominee’s number must be exactly 10 digits.');
    }

    // KYC, when supplied at all.
    const aadhaar = valueOf('aadhaar_number').replace(/\D/g, '');
    if (aadhaar !== '' && aadhaar.length !== 12) {
        complain('aadhaar_number', 'The Aadhaar number must be exactly 12 digits.');
    }

    const pan = valueOf('pan_number');
    if (pan !== '' && !/^[A-Z]{5}[0-9]{4}[A-Z]$/.test(pan)) {
        complain('pan_number', 'A PAN is five letters, four digits, then one letter — e.g. ABCDE1234F.');
    }

    ['permanent_pincode', 'current_pincode'].forEach((name) => {
        const pin = valueOf(name);
        if (pin !== '' && pin.length !== 6) complain(name, 'A PIN code is exactly 6 digits.');
    });

    // Pairs where half an answer is no answer.
    //
    // The father / spouse relationship is NOT checked here. It is a hidden
    // field fixed at "S/o", so it is always present — pairing it with the name
    // would report a missing name on every registration that legitimately has
    // none. The server clears the relationship instead when the name is blank.
    if (valueOf('nominee_name') !== '' && valueOf('nominee_relation') === '') {
        complain('nominee_relation', 'Choose how the nominee is related to this member.');
    }

    const otherValue = root.querySelector('[data-nominee-relation]')?.dataset.otherValue || 'other';
    if (valueOf('nominee_relation') === otherValue && valueOf('nominee_relation_other') === '') {
        complain('nominee_relation_other', 'Type the relationship, since it is not on the list.');
    }

    return problems;
}

/**
 * Paint the problems onto the form and take the operator to the first one.
 *
 * Opening the section matters as much as the message: a red field inside a
 * collapsed panel is a form that looks like it silently refused to save.
 */
function showProblems(root, problems) {
    root.querySelectorAll('.js-invalid-feedback').forEach((el) => el.remove());
    root.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));

    problems.forEach(({ field, message }) => {
        field.classList.add('is-invalid');

        const feedback = document.createElement('div');
        feedback.className = 'invalid-feedback d-block js-invalid-feedback';
        feedback.textContent = message;

        // The mobile fields wrap their input in an .input-group, so the message
        // goes after the group rather than inside it, where Bootstrap's flex
        // row would lay it out as another column.
        const anchor = field.closest('.input-group') ?? field;
        anchor.insertAdjacentElement('afterend', feedback);
    });

    const first = problems[0].field;
    const panel = first.closest('.collapse');

    if (panel && !panel.classList.contains('show')) {
        window.bootstrap.Collapse.getOrCreateInstance(panel, { toggle: false }).show();
        panel.addEventListener('shown.bs.collapse', () => first.focus(), { once: true });
    } else {
        first.focus();
    }

    first.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

/**
 * The confirmation an operator sees before a member is created.
 *
 * Client-confirmed 2026-09-02. It names the member, because "Are you sure?" is
 * a question people learn to click through — a dialog that says
 * "Register Mr. Rahul Sharma?" is one they actually read, and it catches the
 * case where the form was filled in for the wrong person.
 *
 * Only on CREATE. Registration allocates a permanent member code that is never
 * reissued; saving a correction to an existing record does not, so a dialog
 * there would be noise an operator learns to dismiss.
 */
function initSubmitConfirm(root) {
    const formEl = root.closest('form');
    if (!formEl || formEl.dataset.confirmCreate === undefined) return;

    formEl.addEventListener('submit', async (event) => {
        if (formEl.dataset.confirmed === 'yes') return;

        event.preventDefault();

        const problems = findProblems(root);

        if (problems.length > 0) {
            showProblems(root, problems);

            window.App?.notify?.(
                problems.length === 1
                    ? 'One field needs attention before this member can be created.'
                    : `${problems.length} fields need attention before this member can be created.`,
                'danger',
            );

            return;
        }

        const value = (name) => (root.querySelector(`[name="${name}"]`)?.value ?? '').trim();

        const salutation = value('salutation');
        const name = value('name');
        const fullName = [salutation, name].filter(Boolean).join(' ');
        const sponsorName = root.querySelector('[data-sponsor-name]')?.textContent?.trim();

        const details = [
            ['Name', fullName],
            ['Mobile', `+91 ${value('mobile')}`],
            ['Designation', value('designation')],
            ['Joining date', value('joining_date')],
            ['Sponsor', sponsorName || formEl.dataset.clubName || 'None'],
        ];

        const aadhaar = value('aadhaar_number');
        if (aadhaar) details.push(['Aadhaar', aadhaar]);

        const nominee = value('nominee_name');
        if (nominee) details.push(['Nominee', nominee]);

        const confirmed = await window.App.confirm({
            title: `Register ${fullName}?`,
            text: 'A permanent Member ID is allocated on creation and is never reissued.',
            details,
            confirmText: 'Yes, create member',
            variant: 'primary',
            icon: 'question',
        });

        if (!confirmed) return;

        formEl.dataset.confirmed = 'yes';

        // Stops a double-click from allocating two member codes while the
        // first request is still in flight.
        formEl.querySelectorAll('[type="submit"]').forEach((button) => {
            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Creating…';
        });

        formEl.submit();
    });
}

/* ------------------------------------------------------------------ */

document.addEventListener('DOMContentLoaded', () => {
    const root = form();
    if (!root) return;

    initSections(root);
    initIdentity(root);
    initMobiles(root);
    initKycFields(root);
    initAddress(root);
    initNomineeRelation(root);
    initUploads(root);
    initPhoto(root);
    initSubmitConfirm(root);
});
