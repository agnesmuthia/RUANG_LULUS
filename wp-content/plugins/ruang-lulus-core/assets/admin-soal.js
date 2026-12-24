/* Pemilih gambar pada formulir soal, memakai Media Library bawaan WordPress. */
document.querySelectorAll('[data-rl-gambar]').forEach((box) => {
    const input = box.querySelector('input');
    const preview = box.querySelector('[data-pratinjau]');
    const remove = box.querySelector('[data-hapus]');
    const set = (id, url) => {
        input.value = id;
        remove.hidden = !id;
        preview.replaceChildren();

        if (url) {
            const image = new Image();
            image.src = url;
            image.alt = '';
            preview.append(image);
        }
    };

    box.querySelector('[data-pilih]').addEventListener('click', () => {
        const frame = wp.media({ title: 'Pilih gambar', library: { type: 'image' }, multiple: false });
        frame.on('select', () => {
            const { id, url } = frame.state().get('selection').first().toJSON();
            set(id, url);
        });
        frame.open();
    });
    remove.addEventListener('click', () => set(0, ''));
});
