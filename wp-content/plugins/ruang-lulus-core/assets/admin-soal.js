/* Pemilih gambar dan rekaman pada formulir soal, memakai Media Library bawaan WordPress. */
document.querySelectorAll('[data-rl-gambar]').forEach((box) => {
    const jenis = box.dataset.rlGambar;
    const input = box.querySelector('input');
    const preview = box.querySelector('[data-pratinjau]');
    const remove = box.querySelector('[data-hapus]');
    const set = (id, url) => {
        input.value = id;
        remove.hidden = !id;
        preview.replaceChildren();

        if (url) {
            preview.append(jenis === 'audio'
                ? Object.assign(document.createElement('audio'), { src: url, controls: true })
                : Object.assign(new Image(), { src: url, alt: '' }));
        }
    };

    box.querySelector('[data-pilih]').addEventListener('click', () => {
        const frame = wp.media({ title: jenis === 'audio' ? 'Pilih rekaman' : 'Pilih gambar', library: { type: jenis }, multiple: false });
        frame.on('select', () => {
            const { id, url } = frame.state().get('selection').first().toJSON();
            set(id, url);
        });
        frame.open();
    });
    remove.addEventListener('click', () => set(0, ''));
});
