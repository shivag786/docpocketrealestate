/* ------------------------------------------------------------------ */
/* Preparing an image for upload                                       */
/* ------------------------------------------------------------------ */

/**
 * Shrink and re-encode a chosen image BEFORE it is sent.
 *
 * This is the fix for "the scan failed to upload". A photo of an Aadhaar card
 * taken on a phone is 3–8 MB, and PHP's `upload_max_filesize` is 2 MB on a
 * default install — so the file was discarded before the application ever saw
 * it, and Laravel could only report that it "failed to upload".
 *
 * The browser has already decoded the image to preview it, so re-encoding it to
 * WebP at the stored size costs nothing extra and turns 8 MB into a few hundred
 * kilobytes. The upload then never approaches the limit, on any server.
 *
 * The server re-encodes again on arrival — that is the copy that counts, and it
 * still runs for a browser that cannot do this. This only makes the file small
 * enough to arrive.
 *
 * Resolves with the ORIGINAL file if anything goes wrong: a failed shrink must
 * degrade to the old behaviour, not to a lost document.
 *
 * @param {File} file
 * @param {{maxDimension?: number, quality?: number}} options
 * @returns {Promise<File>}
 */
export function prepareImage(file, { maxDimension = 2000, quality = 0.82 } = {}) {
    return new Promise((resolve) => {
        if (!file.type.startsWith('image/') || typeof document.createElement('canvas').toBlob !== 'function') {
            resolve(file);

            return;
        }

        const url = URL.createObjectURL(file);
        const image = new Image();

        const done = (result) => {
            URL.revokeObjectURL(url);
            resolve(result);
        };

        image.onerror = () => done(file);

        image.onload = () => {
            try {
                const longest = Math.max(image.width, image.height);
                const scale = longest > maxDimension ? maxDimension / longest : 1;

                const canvas = document.createElement('canvas');
                canvas.width = Math.max(1, Math.round(image.width * scale));
                canvas.height = Math.max(1, Math.round(image.height * scale));

                const ctx = canvas.getContext('2d');
                // A transparent PNG would otherwise flatten to black.
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);
                ctx.drawImage(image, 0, 0, canvas.width, canvas.height);

                canvas.toBlob(
                    (blob) => {
                        // Keep whichever is smaller. An already-tiny WebP can
                        // come back LARGER after a re-encode, and sending the
                        // bigger of the two would be a pointless loss of
                        // quality.
                        if (!blob || blob.size >= file.size) {
                            done(file);

                            return;
                        }

                        const name = file.name.replace(/\.[^.]+$/, '') || 'upload';
                        done(new File([blob], `${name}.webp`, { type: 'image/webp' }));
                    },
                    'image/webp',
                    quality,
                );
            } catch {
                done(file);
            }
        };

        image.src = url;
    });
}

/** Put a File back into a file input, which cannot be assigned directly. */
export function setInputFile(input, file) {
    const transfer = new DataTransfer();
    transfer.items.add(file);
    input.files = transfer.files;
}
