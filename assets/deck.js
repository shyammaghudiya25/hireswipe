// Candidate deck: drag, buttons and arrow keys. Saves through decision.php.
(function () {
  'use strict';
  const deck = document.getElementById('deck');
  if (!deck) return;
  const row = document.getElementById('deckRow');
  const done = document.getElementById('deckDone');
  const left = document.getElementById('leftCount');
  const list = document.getElementById('pickedList');
  const POS = ['pos-0', 'pos-1', 'pos-2'];
  const THRESHOLD = 90;
  let remaining = parseInt(deck.dataset.total, 10) || 0;
  let saving = 0;

  const cards = () => [...deck.querySelectorAll('.swipe-card:not(.fly-left):not(.fly-right)')];

  function layout() {
    const all = cards();
    all.forEach((card, i) => {
      card.classList.remove(...POS, 'pos-hidden');
      card.classList.add(POS[i] || 'pos-hidden');
      card.inert = i !== 0;
    });
    const empty = all.length === 0;
    row.hidden = empty;
    done.hidden = !empty;
    // The page loads candidates in batches: fetch the next batch when this one is finished.
    if (empty && remaining > 0 && saving === 0) location.reload();
  }

  function showCount() {
    if (left) left.textContent = remaining + ' to review';
  }

  function addPicked(card) {
    const li = document.createElement('li');
    const av = document.createElement('span');
    av.className = 'avatar';
    av.innerHTML = window.hsArt(card.dataset.name, 2, 2);
    const photo = card.querySelector('.face');
    if (photo) { const p = photo.cloneNode(); p.removeAttribute('onerror'); p.className = ''; av.appendChild(p); }
    const box = document.createElement('div');
    const name = document.createElement('b');
    name.textContent = card.dataset.name;
    const link = document.createElement('a');
    link.href = 'interviews.php?candidate=' + encodeURIComponent(card.dataset.id);
    link.textContent = 'Schedule interview';
    box.append(name, link);
    li.append(av, box);
    list.prepend(li);
    while (list.children.length > 6) list.lastElementChild.remove();
    document.getElementById('pickedNone').hidden = true;
  }

  async function save(card, decision) {
    const body = new FormData();
    body.append('csrf', deck.dataset.csrf);
    body.append('employee_id', card.dataset.id);
    body.append('decision', decision);
    saving++;
    try {
      const res = await fetch('decision.php', {
        method: 'POST', body, headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' }
      });
      if (res.status === 401) { location.href = 'login.php'; return; }
      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.ok) throw new Error(data.error || 'The decision was not saved. Try again.');
      remaining = Math.max(0, remaining - 1);
      showCount();
      document.getElementById('count-accepted').textContent = data.counts.accepted;
      document.getElementById('count-rejected').textContent = data.counts.rejected;
      if (decision === 'accepted') addPicked(card);
      window.hsToast((decision === 'accepted' ? 'Accepted ' : 'Rejected ') + card.dataset.name, decision === 'accepted' ? 'ok' : '');
      saving--;
    } catch (err) {
      saving--;
      // Not saved: put the card back on top so nobody is lost.
      setTimeout(() => {
        card.classList.remove('fly-left', 'fly-right');
        delete card.dataset.gone;
        deck.prepend(card);
        layout();
      }, 520);
      window.hsToast(err instanceof TypeError ? 'No connection. The card is back on top, so try again.' : err.message, 'bad');
      return;
    }
    if (cards().length === 0) layout();
  }

  function decide(dir) {
    const card = deck.querySelector('.swipe-card.pos-0');
    if (!card || card.dataset.gone) return;
    card.dataset.gone = '1';
    verdict(card, dir === 'right' ? 1 : -1);
    card.style.transform = '';
    card.classList.remove('dragging');
    card.getBoundingClientRect();
    card.classList.add(dir === 'right' ? 'fly-right' : 'fly-left');
    save(card, dir === 'right' ? 'accepted' : 'rejected');
    layout();
    setTimeout(() => { if (card.dataset.gone) card.remove(); verdict(card, 0); }, 500);
  }

  function verdict(card, amount) {
    card.querySelector('.verdict.yes').style.opacity = Math.max(0, amount);
    card.querySelector('.verdict.no').style.opacity = Math.max(0, -amount);
    card.style.setProperty('--turn', amount * 90 + 'deg');   // the artwork turns with the swipe
  }

  // Drag: the card follows the pointer and its artwork turns.
  let drag = null;
  deck.addEventListener('pointerdown', ev => {
    const card = ev.target.closest('.swipe-card.pos-0');
    if (!card || card.dataset.gone || (ev.pointerType === 'mouse' && ev.button !== 0)) return;
    drag = { card, x: ev.clientX, dx: 0, id: ev.pointerId };
    card.setPointerCapture(ev.pointerId);
    card.classList.add('dragging');
  });
  deck.addEventListener('pointermove', ev => {
    if (!drag || ev.pointerId !== drag.id) return;
    drag.dx = ev.clientX - drag.x;
    drag.card.style.transform = 'translateX(' + drag.dx + 'px) rotate(' + drag.dx * 0.03 + 'deg)';
    verdict(drag.card, Math.max(-1, Math.min(1, drag.dx / THRESHOLD)));
  });
  function release(ev) {
    if (!drag || ev.pointerId !== drag.id) return;
    const { card, dx } = drag;
    drag = null;
    card.classList.remove('dragging');
    if (ev.type === 'pointerup' && Math.abs(dx) >= THRESHOLD) { decide(dx > 0 ? 'right' : 'left'); return; }
    card.style.transform = '';
    verdict(card, 0);
  }
  deck.addEventListener('pointerup', release);
  deck.addEventListener('pointercancel', release);

  document.getElementById('btnReject').addEventListener('click', () => decide('left'));
  document.getElementById('btnAccept').addEventListener('click', () => decide('right'));
  window.addEventListener('keydown', ev => {
    if (ev.repeat || ev.ctrlKey || ev.metaKey || ev.altKey || ev.target.closest('input, textarea, select')) return;
    if (ev.key === 'ArrowLeft') decide('left');
    if (ev.key === 'ArrowRight') decide('right');
  });

  layout();
})();
