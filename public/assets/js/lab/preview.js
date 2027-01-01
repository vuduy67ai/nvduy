(() => {
  const root = document.querySelector('[data-preview]');
  const btn = document.querySelector('#previewEngine');
  const message = document.querySelector('#previewMessage');
  function invalidate() {
    if (!root.hidden) {
      AILabEngines.unmount(root);
      root.hidden = true;
      message.textContent = 'Cấu hình đã đổi. Xem trước lại để áp dụng.';
    }
  }
  btn.form.elements.config_json.addEventListener('input', invalidate);
  const engine = btn.form.elements.engine_key,
    settings = btn.form.elements.config_json;
  const saved = new Map();
  let previous = engine.value;
  engine.addEventListener('change', () => {
    invalidate();
    saved.set(previous, settings.value);
    previous = engine.value;
    settings.value = saved.get(previous) ?? '{}';
  });
  btn.onclick = async () => {
    btn.disabled = true;
    message.textContent = 'Đang kiểm tra…';
    try {
      const values = new FormData(btn.form);
      const body = new URLSearchParams();
      for (const name of ['engine_key', 'config_json', 'csrf_token'])
        body.set(name, values.get(name));
      const response = await fetch(btn.dataset.url, { method: 'POST', body });
      const data = await response.json();
      if (!data.ok) throw new Error(data.message);
      root.hidden = false;
      AILabEngines.mount(root, data.engine, data.config);
      const issue = document.querySelector('#labError');
      if (issue && issue.textContent.includes('JSON')) issue.hidden = true;
      message.textContent = 'Đây là bản xem trước, chưa lưu.';
    } catch (e) {
      message.textContent = e.message;
    } finally {
      btn.disabled = false;
    }
  };
})();
