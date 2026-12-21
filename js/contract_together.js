// Send to Sign's agreements to sign together (agent/modals/contract/contract_send.php):
// ticking one ticks what it is under, unless that is signed already, and
// unticking one unticks what is under it - an add-on isn't signed without its
// statement of work. The server checks what waits for what again.
//
// Wrapped in an IIFE because a modal can be opened, closed and opened again
// in one page load, which re-runs this file.

(function () {
    document.querySelectorAll('[data-contract-together]:not([data-wired])').forEach(function (list) {
        list.setAttribute('data-wired', '1');
        const boxes = Array.from(list.querySelectorAll('input[type=checkbox]'));
        list.addEventListener('change', function (event) {
            // In the order of the tree, so one pass down reaches everything under it
            let below = [event.target.value];
            if (!event.target.checked) {
                boxes.forEach(function (box) {
                    if (below.includes(box.dataset.togetherParent)) {
                        box.checked = false;
                        below.push(box.value);
                    }
                });
                return;
            }
            let box = event.target;
            while ((box = boxes.find(function (b) { return b.value === box.dataset.togetherParent; })) && !box.hasAttribute('data-together-signed')) {
                box.checked = true;
            }
        });
    });
})();
