(() => {
  'use strict';
  if (typeof window === 'undefined') return;
  const engines = new Map();
  const live = new WeakMap();
  window.AILabEngines = Object.freeze({
    // Cấu hình v1 của NVDUY LAB. Dữ liệu mô phỏng chỉ nằm sau dấu #.
    share(link, settings) {
      const data = JSON.stringify({ version: 1, mode: 'lab', step: 0, speed: 1, ...settings });
      const hash = btoa(data).replaceAll('+', '-').replaceAll('/', '_').replace(/=+$/, '');
      link.hash = 'lab=' + hash;
    },
    register(key, factory) {
      if (engines.has(key)) throw new Error('Engine trùng tên');
      engines.set(key, factory);
    },
    unmount(root) {
      live.get(root)?.destroy();
      live.delete(root);
    },
    mount(root, key, config) {
      this.unmount(root);
      const factory = engines.get(key);
      if (!factory) throw new Error('Chưa có mô phỏng tương ứng.');
      live.set(root, factory(root, config));
    },
  });
})();
