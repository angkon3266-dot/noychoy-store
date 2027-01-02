{{-- The Share PDF button of a PO's page. The form includes it too: its Save
     swaps that page in without running its scripts (admin-ajax.js), and the
     button came up empty. --}}
@push('scripts')
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('poShare', (url, filename, text) => ({
            busy: false,
            note: '',
            file: null,
            async share() {
                this.busy = true;
                this.note = '';
                try {
                    // Built once and kept: a second tap shares at once.
                    if (!this.file) {
                        const res = await fetch(url, { credentials: 'same-origin' });
                        if (!res.ok) throw new Error('The PDF could not be made (' + res.status + ').');
                        // A lapsed login answers 200 with the sign-in page, not a PDF.
                        if (!(res.headers.get('content-type') || '').includes('pdf')) throw new Error('The PDF could not be made — reload the page (you may need to sign in again) and try once more.');
                        this.file = new File([await res.blob()], filename, { type: 'application/pdf' });
                    }
                    const file = this.file, blob = file;

                    if (navigator.canShare && navigator.canShare({ files: [file] })) {
                        try {
                            await navigator.share({ files: [file], title: filename, text });
                        } catch (e) {
                            // Closing the share sheet is not an error. A slow PDF can
                            // outlast the tap that asked for it: the browser then wants
                            // a fresh tap, and the file is ready for it.
                            if (e.name === 'NotAllowedError') {
                                this.note = 'The PDF is ready — tap Share PDF again.';
                            } else if (e.name !== 'AbortError') {
                                throw e;
                            }
                        }
                    } else {
                        // No file sharing here (e.g. Firefox): save it to attach by hand.
                        const a = document.createElement('a');
                        a.href = URL.createObjectURL(blob);
                        a.download = filename;
                        document.body.appendChild(a);
                        a.click();
                        a.remove();
                        setTimeout(() => URL.revokeObjectURL(a.href), 10000);
                        this.note = 'This browser can\'t hand a file to other apps, so the PDF was downloaded — attach it from your downloads.';
                    }
                } catch (e) {
                    this.note = e instanceof TypeError
                        ? 'Could not reach the store to make the PDF — check the connection and try again.'
                        : (e.message || 'Sharing failed.');
                } finally {
                    this.busy = false;
                }
            },
        }));
    });
</script>
@endpush
