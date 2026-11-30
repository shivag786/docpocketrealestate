{{--
    The passport-photo crop dialog.

    Written by hand rather than pulled in as a cropping library: this needs one
    fixed aspect ratio, pan and zoom, and nothing else. A dependency for that
    would be several hundred kilobytes shipped to every admin page to replace
    about a hundred lines of canvas work, and it would be one more thing to keep
    current in an application that is installed on a customer's own server.

    The crop happens in the BROWSER and the cropped JPEG is what gets uploaded.
    That is deliberate: the operator approves an image on screen and that exact
    image is stored, with no server-side second crop that could disagree with
    what they saw.
--}}
<div class="modal fade" id="member-photo-cropper" tabindex="-1" aria-hidden="true" data-cropper>
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-crop me-2"></i>Adjust the photo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <p class="text-muted small">
                    Drag to move, scroll or use the slider to zoom. The shaded area is
                    what will be saved.
                </p>

                <div class="cropper-stage" data-cropper-stage>
                    <canvas data-cropper-canvas></canvas>
                </div>

                <div class="d-flex align-items-center gap-3 mt-3">
                    <i class="bi bi-zoom-out text-muted"></i>
                    <input type="range" class="form-range flex-grow-1"
                           min="1" max="4" step="0.01" value="1" data-cropper-zoom
                           aria-label="Zoom">
                    <i class="bi bi-zoom-in text-muted"></i>

                    <button type="button" class="btn btn-sm btn-outline-secondary flex-shrink-0"
                            data-cropper-reset title="Reset">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </button>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" data-cropper-apply>
                    <i class="bi bi-check-lg me-1"></i>Use this photo
                </button>
            </div>
        </div>
    </div>
</div>
