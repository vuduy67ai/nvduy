(() => {
  'use strict';
  const $ = s => document.querySelector(s);
  const form = $('#edit82');
  if (!form) return;
  const input = form.elements;
  const file = $('#upload82');
  const preview = $('#preview82');
  const frame = $('.m82-frame');
  const hint = $('#hint82');
  const pin = $('.m82-pin');
  const save = $('.m82-save button');
  const picks = [...document.querySelectorAll('[data-pick]')];
  const assets = [...document.querySelectorAll('.m82-grid article')];
  const status = message => { hint.textContent = message; };
  const active = () => !!(Number(input.asset_id.value) || file.files.length);
  let change = 0;

  $('#target82').addEventListener('change', e => e.target.form.submit());
  function refresh(marker) {
    const edit = active() && !preview.hidden;
    save.disabled = !edit || !preview.naturalWidth;
    pin.hidden = true;
    if (!input.fit) return;
    const canFocus = edit && input.fit.value === 'cover';
    $('#position82').textContent = input.fit.value === 'cover' ? 'Điểm lấy nét' : 'Căn ảnh trong khung';
    frame.classList.toggle('is-focus', canFocus);
    if (edit) frame.style.setProperty('--fit',input.fit.value);
    ['x','y'].forEach(axis => {
      const slider = input['focal_' + axis];
      const percent = slider.value + '%';
      slider.nextElementSibling.textContent = percent;
      if (edit) frame.style.setProperty('--m' + axis, percent);
    });
    pin.hidden = !(marker && canFocus);
  }
  function showDimensions() {
    $('#size82').textContent = preview.naturalWidth ? preview.naturalWidth + ' × ' + preview.naturalHeight : '';
    refresh(false);
  }
  preview.addEventListener('load', showDimensions);
  preview.addEventListener('error', () => {
    status('Không đọc được tệp ảnh');
    save.disabled = true;
  });
  showDimensions();
  function select(src, name, id) {
    input.asset_id.value = id;
    if (input.picked_file) input.picked_file.value = id ? '1' : '0';
    picks.forEach(b => b.setAttribute('aria-pressed', String(b.dataset.pick === String(id))));
    $('.m82-empty').hidden = true;
    preview.hidden = false;
    preview.src = src;
    $('#file82').textContent = name;
    status('Xem trước · chưa lưu');
    refresh(false);
    if (preview.complete) showDimensions();
  }
  file.addEventListener('change', () => {
    const n = ++change;
    const f = file.files[0];
    if (!f) { refresh(false); return; }
    if (f.size > 5242880 || !/[.](png|jpe?g|webp)$/i.test(f.name)) {
      file.value = '';
      status('Chọn PNG, JPG hoặc WebP tối đa 5 MB');
      refresh(false);
      return;
    }
    save.disabled = true;
    const reader = new FileReader();
    reader.onload = () => { if (n === change) select(reader.result, f.name, 0); };
    reader.onerror = () => { if (n === change) status('Hãy thử lại với một tệp khác'); };
    reader.readAsDataURL(f);
  });
  picks.forEach(b => b.addEventListener('click', () => {
    change++;
    file.value = '';
    select(b.querySelector('img').src, b.closest('article').dataset.name, b.dataset.pick);
    form.scrollIntoView({behavior:'smooth', block:'start'});
    (input.alt_text || file).focus({preventScroll:true});
  }));
  $('#search82').addEventListener('input', e => {
    const query = e.target.value.trim().toLocaleLowerCase('vi');
    assets.forEach(el => { el.hidden = !el.dataset.name.toLocaleLowerCase('vi').includes(query); });
    $('#empty82').hidden = assets.some(el => !el.hidden);
  });
  if (input.fit) {
    input.fit.addEventListener('change', () => refresh(false));
    [input.focal_x, input.focal_y].forEach(s => {
      s.addEventListener('input', () => refresh(true));
      s.addEventListener('change', () => refresh(false));
    });
    $('#center82').addEventListener('click', () => {
      input.focal_x.value = input.focal_y.value = '50';
      refresh(false);
    });
    preview.addEventListener('click', e => {
      if (!frame.classList.contains('is-focus')) return;
      const rect = preview.getBoundingClientRect();
      input.focal_x.value = Math.round((e.clientX-rect.left)*100/rect.width);
      input.focal_y.value = Math.round((e.clientY-rect.top)*100/rect.height);
      refresh(true);
    });
    frame.addEventListener('pointerleave', () => refresh(false));
  }
})();
