// Shared behaviour: menus, toasts, confirm dialogs, show password, live card preview, playful artwork.
(function () {
  'use strict';

  // ---------- Menus ----------
  const menus = [...document.querySelectorAll('.menu')];
  function closeMenus(except) {
    menus.forEach(m => {
      if (m === except) return;
      m.classList.remove('open');
      m.querySelector('[data-menu-toggle]')?.setAttribute('aria-expanded', 'false');
    });
  }
  menus.forEach(menu => {
    const toggle = menu.querySelector('[data-menu-toggle]');
    toggle.addEventListener('click', () => {
      const open = menu.classList.toggle('open');
      toggle.setAttribute('aria-expanded', String(open));
      closeMenus(menu);
    });
    menu.addEventListener('keydown', ev => {
      if (ev.key === 'Escape' && menu.classList.contains('open')) { closeMenus(); toggle.focus(); }
    });
  });
  document.addEventListener('click', ev => { if (!ev.target.closest('.menu')) closeMenus(); });

  // ---------- Toasts ----------
  window.hsToast = function (message, kind) {
    const box = document.getElementById('toasts');
    if (!box) return;
    const el = document.createElement('div');
    el.className = 'toast ' + (kind || '');
    el.textContent = message;
    box.appendChild(el);
    setTimeout(() => el.remove(), kind === 'bad' ? 6000 : 2600);
  };

  // ---------- Confirm before a destructive form ----------
  document.querySelectorAll('form[data-confirm]').forEach(form => {
    form.addEventListener('submit', ev => {
      if (form.dataset.confirmed) return;
      ev.preventDefault();
      const d = document.createElement('dialog');
      d.className = 'confirm';
      d.innerHTML = '<h2></h2><p></p><div><button type="button" class="btn btn-line"></button><button type="button" class="btn btn-danger"></button></div>';
      d.querySelector('h2').textContent = form.dataset.confirm;
      d.querySelector('p').textContent = form.dataset.detail || '';
      const [keep, go] = d.querySelectorAll('button');
      keep.textContent = form.dataset.keep || 'Go back';
      go.textContent = form.dataset.go || 'Continue';
      keep.onclick = () => d.close();
      go.onclick = () => { form.dataset.confirmed = '1'; form.submit(); };
      d.addEventListener('close', () => d.remove());
      document.body.appendChild(d);
      d.showModal();
    });
  });

  // ---------- Show / hide password ----------
  document.querySelectorAll('.reveal').forEach(box => {
    const input = box.querySelector('input');
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.textContent = 'Show';
    btn.setAttribute('aria-label', 'Show password');
    btn.onclick = () => {
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.textContent = show ? 'Hide' : 'Show';
      btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    };
    box.appendChild(btn);
  });

  // ---------- Filters on small screens ----------
  document.querySelector('.filter-toggle')?.addEventListener('click', ev => {
    const open = document.querySelector('.filters').classList.toggle('show');
    ev.currentTarget.setAttribute('aria-expanded', String(open));
  });

  // ---------- Artwork tiles turn when the pointer passes over them ----------
  document.querySelectorAll('.art.play > svg').forEach(tile => {
    const shape = tile.querySelector('.t');
    tile.addEventListener('pointerenter', () => {
      shape.style.setProperty('--r', parseInt(shape.style.getPropertyValue('--r'), 10) + 90 + 'deg');
    });
  });

  // ---------- Live card on the sign-up page ----------
  const live = document.querySelector('[data-live-card]');
  if (live) {
    const get = id => (document.getElementById(id)?.value || '').trim();
    const put = (name, text) => { live.querySelector('[data-b="' + name + '"]').textContent = text; };
    let drawn = '';
    const render = () => {
      const name = get('full_name');
      const years = parseFloat(get('experience_years'));
      const pay = parseFloat(get('expected_salary'));
      put('name', name || 'Your name');
      if (name !== drawn) {
        drawn = name;
        live.querySelector('.card-art > .art').outerHTML = window.hsArt(name || 'Your name', 4, 4);
      }
      put('qual', get('qualification') || 'Your qualification');
      put('location', get('location') || 'Your city');
      put('industry', get('industry') || 'Any');
      put('exp', years > 0 ? years + (years === 1 ? ' year' : ' years') : 'Fresher');
      put('pay', pay > 0 ? '₹' + Math.round(pay).toLocaleString('en-IN') : 'Not specified');
      const chips = live.querySelector('.chips');
      chips.replaceChildren(...get('skills').split(',').map(s => s.trim()).filter(Boolean).slice(0, 7).map(s => {
        const li = document.createElement('li'); li.textContent = s; return li;
      }));
    };
    document.querySelector('form').addEventListener('input', render);
    document.getElementById('picture')?.addEventListener('change', ev => {
      live.querySelector('.face')?.remove();
      const file = ev.target.files[0];
      if (!file || !file.type.startsWith('image/')) return;
      const img = new Image();
      img.alt = '';
      img.className = 'face';
      img.src = URL.createObjectURL(file);
      live.querySelector('.card-art').appendChild(img);
    });
    render();
  }
})();
