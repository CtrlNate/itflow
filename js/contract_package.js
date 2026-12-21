// Agreements signed together (includes/contract_package.php) - the signature
// given once on the pad (js/signature_pad.js) shown in each Sign here box as
// it is ticked, and how many are signed so far. A box ticked before there is
// a name and a signature sends you to the pad instead. The boxes are plain
// required checkboxes, so the form works, and is checked, without this. No
// inline styles or data: pictures: the client portal's
// Content-Security-Policy allows neither.

(function () {
    const page = document.querySelector('[data-contract-package]');
    const pad = page && page.querySelector('[data-signature-pad]');
    if (!pad) {
        return;
    }
    const slots = Array.from(page.querySelectorAll('[data-package-slot]'));
    const progress = page.querySelector('[data-package-progress]');
    const name = pad.querySelector('[data-signature-name]');
    const mode = pad.querySelector('[data-signature-mode]');
    const drawing = pad.querySelector('[data-signature-canvas]');
    const hint = pad.querySelector('[data-signature-hint]');

    // The pad hides its hint once something is drawn
    function given() {
        return name.value.trim() !== '' && (mode.value !== 'draw' || hint.hidden);
    }

    function show(slot) {
        const box = slot.querySelector('input');
        const on = box.checked;
        const typed = slot.querySelector('.itflow-contract-signature-typed');
        const canvas = slot.querySelector('canvas');
        const signer = slot.querySelector('[data-package-signer]');
        slot.classList.toggle('is-signed', on);
        slot.querySelector('.itflow-contract-slot-todo').hidden = on;
        slot.querySelector('.itflow-contract-signature-mark').hidden = !on;
        signer.hidden = !on;
        if (on) {
            signer.textContent = name.value.trim();
            typed.hidden = mode.value === 'draw';
            canvas.hidden = mode.value !== 'draw';
            typed.textContent = name.value.trim();
            if (mode.value === 'draw' && drawing.width) {
                canvas.width = drawing.width;
                canvas.height = drawing.height;
                canvas.getContext('2d').drawImage(drawing, 0, 0);
            }
        }
        const step = page.querySelector('[data-package-step="' + slot.dataset.packageSlot + '"]');
        step.className = on ? 'fas fa-fw fa-check-circle text-success' : 'far fa-fw fa-circle';
    }

    function draw() {
        slots.forEach(function (slot) {
            // The signature was taken back - so is what was signed with it
            if (!given()) {
                slot.querySelector('input').checked = false;
            }
            show(slot);
        });
        const done = slots.filter(function (slot) { return slot.querySelector('input').checked; }).length;
        progress.textContent = done + ' of ' + slots.length + ' signed';
    }

    slots.forEach(function (slot) {
        slot.querySelector('input').addEventListener('change', function (event) {
            if (event.target.checked && !given()) {
                event.target.checked = false;
                const missing = name.value.trim() === '' ? name : drawing;
                missing.scrollIntoView({ block: 'center', behavior: 'smooth' });
                if (missing === name) {
                    name.focus({ preventScroll: true });
                } else {
                    hint.textContent = 'Draw your signature here first - or choose Type';
                    hint.classList.add('is-error');
                }
            }
            draw();
        });
    });
    // The pad's own handlers have run by the time these do
    name.addEventListener('input', draw);
    pad.addEventListener('click', function () { setTimeout(draw, 0); });
    drawing.addEventListener('pointerup', function () { setTimeout(draw, 0); });

    draw();
})();
