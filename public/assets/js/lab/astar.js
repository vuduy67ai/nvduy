// A* trên 17 × 9 ô. Cùng thứ tự xét hàng xóm và quy tắc xử lý hòa với NVDUY LAB.
(() => {
  'use strict';
  const width = 17,
    height = 9,
    count = width * height;
  const col = (i) => i % width,
    row = (i) => Math.floor(i / width);
  function sample() {
    const flat = [
      '.................',
      '...#.....###.....',
      '.#.#..#......#.G.',
      '.#....#.##.###...',
      '...##.#..#.......',
      '.#....#..####.#..',
      '.S..#.......#.#..',
      '....###..#.......',
      '.................',
    ].join('');
    return {
      width,
      height,
      start: flat.indexOf('S'),
      goal: flat.indexOf('G'),
      cells: Array.from(flat, (c) => (c === '#' ? 0 : 1)),
    };
  }
  function solve({ start, goal, cells }) {
    const h = (i) => Math.abs(col(i) - col(goal)) + Math.abs(row(i) - row(goal));
    const parent = new Int16Array(count).fill(-1);
    const cost = new Float64Array(count).fill(Infinity);
    const seen = new Uint8Array(count);
    const visits = [],
      open = [],
      path = [];
    let order = 0;
    const queue = (i) => open.push({ i, g: cost[i], h: h(i), f: cost[i] + h(i), order: order++ });
    cost[start] = 0;
    queue(start);
    while (open.length) {
      let best = 0;
      for (let n = 1; n < open.length; n++) {
        const a = open[n],
          b = open[best];
        if ((a.f - b.f || a.h - b.h || a.order - b.order) < 0) best = n;
      }
      const item = open.splice(best, 1)[0],
        at = item.i;
      if (seen[at]) continue;
      seen[at] = 1;
      visits.push(item);
      if (at === goal) {
        for (let j = at; j >= 0; j = parent[j]) path.push(j);
        path.reverse();
        break;
      }
      for (const n of [at - width, at + 1, at + width, at - 1]) {
        if (!cells[n] || seen[n] || Math.abs(col(n) - col(at)) > 1) continue;
        if (cost[at] + 1 >= cost[n]) continue;
        cost[n] = cost[at] + 1;
        parent[n] = at;
        queue(n);
      }
    }
    return { visits, path };
  }
  const x = (i) => col(i) * 40 + 20,
    y = (i) => row(i) * 40 + 20;
  const point = (i) => x(i) + ' ' + y(i);
  const square = (i) => 'M' + (x(i) - 17) + ' ' + (y(i) - 17) + 'h34v34h-34Z';
  const NS = 'http://www.w3.org/2000/svg';
  let serial = 0;
  function drawBoard(box, preview) {
    const id = 'az' + ++serial;
    const svg = document.createElementNS(NS, 'svg');
    svg.setAttribute('viewBox', '0 0 680 360');
    svg.setAttribute('aria-hidden', 'true');
    svg.innerHTML =
      '<defs>' +
      '<pattern id="' +
      id +
      '-mesh" width="40" height="40" patternUnits="userSpaceOnUse">' +
      '<path d="M40 0H0V40" fill="none" stroke="var(--border)" stroke-width="1.4"/>' +
      '<circle cx="20" cy="20" r="1.6" fill="var(--text-muted)" opacity=".38"/>' +
      '</pattern>' +
      '<pattern id="' +
      id +
      '-hatch" width="8" height="8" patternTransform="rotate(36)" patternUnits="userSpaceOnUse">' +
      '<rect width="8" height="8" fill="var(--surface-alt)"/><path d="M0 0V8" stroke="var(--text-muted)" stroke-opacity=".4" stroke-width="2.7"/>' +
      '</pattern></defs>' +
      '<rect width="680" height="360" fill="url(#' +
      id +
      '-mesh)"/>' +
      '<path class="az-walls" fill="url(#' +
      id +
      '-hatch)" stroke="var(--border-strong)"/>' +
      '<path class="az-seen" fill="currentColor" opacity=".14"/>' +
      '<path class="az-last" fill="currentColor" opacity=".55"/>' +
      '<path class="az-line" pathLength="1" fill="none" stroke="currentColor" stroke-width="7" stroke-linejoin="round" stroke-linecap="round"/>' +
      '<g class="az-start"><circle r="16" fill="currentColor"/><path d="M-4 -8L8 0L-4 8Z" fill="var(--bg)"/></g>' +
      '<g class="az-goal"><circle r="14" fill="var(--surface)" stroke="var(--guide)" stroke-width="5"/><circle r="5.5" fill="var(--guide)"/></g>' +
      '<rect class="az-cursor" width="36" height="36" fill="none" stroke="var(--text)" stroke-width="3"/>';
    box.replaceChildren(svg);
    const get = (name) => svg.querySelector('.az-' + name);
    const walls = get('walls'),
      start = get('start'),
      goal = get('goal'),
      seen = get('seen'),
      last = get('last'),
      line = get('line'),
      cursor = get('cursor');
    function map(b) {
      walls.setAttribute('d', b.cells.map((v, i) => (v ? '' : square(i))).join(''));
      start.setAttribute('transform', 'translate(' + point(b.start) + ')');
      goal.setAttribute('transform', 'translate(' + point(b.goal) + ')');
    }
    function paint(result, n) {
      const { visits, path } = result;
      const done = visits.length === n;
      seen.setAttribute(
        'd',
        visits
          .slice(0, n)
          .map((v) => square(v.i))
          .join(''),
      );
      last.setAttribute('d', n && !done ? square(visits[n - 1].i) : '');
      const d = done && path.length ? 'M' + path.map(point).join('L') : '';
      line.setAttribute('d', d);
      if (d && line.animate)
        line.animate(
          [
            { strokeDasharray: '1', strokeDashoffset: 1 },
            { strokeDasharray: '1', strokeDashoffset: 0 },
          ],
          { duration: preview ? 1050 : 510, easing: 'ease-out' },
        );
    }
    function focus(i) {
      cursor.setAttribute('x', x(i) - 18);
      cursor.setAttribute('y', y(i) - 18);
    }
    return { map, paint, focus };
  }
  document.addEventListener('orbit:mount', () => {
    for (const node of document.querySelectorAll('.az-preview')) {
      const sampleBoard = sample(),
        result = solve(sampleBoard);
      const chart = drawBoard(node, true);
      chart.map(sampleBoard);
      chart.paint(result, result.visits.length);
    }
  });
  window.AILabEngines.register('astar', (root, config) => {
    const saved = Array.from(root.childNodes);
    const abort = new AbortController();
    const on = (el, name, fn) => el.addEventListener(name, fn, { signal: abort.signal });
    const interactive = config.interactive !== false,
      delay = config.speed || 120;
    root.classList.add('az-lab');
    root.innerHTML = `
      <div class="az-canvas">
        <div class="az-toolbar" role="group" aria-label="Công cụ chỉnh bản đồ" ${interactive ? '' : 'hidden'}>
          <button type="button" data-tool="wall" aria-pressed="true">Vẽ tường</button>
          <button type="button" data-tool="erase" aria-pressed="false">Tẩy</button>
          <button type="button" data-tool="start" aria-pressed="false">Điểm đầu</button>
          <button type="button" data-tool="goal" aria-pressed="false">Đích</button>
          <button type="button" data-act="sample">Bản đồ mẫu</button>
          <button type="button" data-act="clear">Xóa tường</button>
        </div>
        <div class="az-map" tabindex="${interactive ? 0 : -1}" role="group" aria-label="Bản đồ tìm đường A*"></div>
        <div class="az-key"><span>Điểm đầu</span><span>Đích</span><span>Tường</span><span>Đã xét</span></div>
        <div class="az-controls">
          <button type="button" class="btn btn-primary" data-act="play">Chạy</button>
          <button type="button" class="btn btn-secondary" data-act="step">Từng bước</button>
          <button type="button" class="btn btn-secondary" data-act="reset">Về đầu</button>
        </div>
        <p class="az-help muted"></p>
      </div>
      <div class="az-side">
        <div class="az-phase" role="status"></div>
        <dl class="az-data">
          <div><dt>Ô đã xét</dt><dd data-value="seen"></dd></div>
          <div><dt>Đường đi</dt><dd data-value="length"></dd></div>
        </dl>
        <div class="az-cost"><div>Điểm ưu tiên</div>
          <div class="az-formula"><span>f <b></b></span> = <span>g <b></b></span> + <span>h <b></b></span></div>
          <p class="az-explain"></p>
        </div>
        <label class="az-rate">Tốc độ <select aria-label="Tốc độ mô phỏng"><option value="0.5">0,5×</option><option value="1" selected>1×</option><option value="2">2×</option><option value="4">4×</option></select></label>
      </div>`;
    const get = (q) => root.querySelector(q),
      act = (name) => get('[data-act=' + name + ']');
    const view = get('.az-map'),
      chart = drawBoard(view, false),
      help = get('.az-help');
    const play = act('play'),
      step = act('step'),
      rate = get('select');
    const numbers = root.querySelectorAll('.az-formula b');
    const tips = {
      wall: 'Chạm hoặc kéo để vẽ tường. Chạm lại một ô tường để xóa.',
      erase: 'Chạm hoặc kéo qua các ô tường để xóa.',
      start: 'Chọn ô trống để dời điểm đầu màu xanh.',
      goal: 'Chọn ô trống để dời đích màu đỏ.',
    };
    const link = root.closest('.lab-detail,.lab-feature')?.querySelector('[data-lab-out="astar"]');
    let board = sample(),
      result,
      progress = 0,
      timer = 0,
      tool = 'wall',
      drag = null,
      focus = board.start;
    view.id = 'az-map-' + serial;
    help.id = 'az-guide-' + serial;
    view.setAttribute('aria-describedby', help.id);
    const done = () => progress === result.visits.length;
    function describe() {
      const type =
        focus === board.start
          ? 'điểm đầu'
          : focus === board.goal
            ? 'đích'
            : board.cells[focus]
              ? 'ô trống'
              : 'tường';
      view.setAttribute(
        'aria-label',
        'Bản đồ A*, ô ' +
          String.fromCharCode(65 + col(focus)) +
          (row(focus) + 1) +
          ', ' +
          type +
          '. Dùng phím mũi tên để di chuyển, Enter để chỉnh ô.',
      );
      chart.focus(focus);
    }
    function paint() {
      const finished = done(),
        ok = finished && result.path.length > 0;
      const item = result.visits[Math.max(0, progress - 1)];
      chart.paint(result, progress);
      const phase = finished
        ? ok
          ? 'Đã đến đích'
          : 'Không có đường đi'
        : timer
          ? 'Đang tìm đường'
          : progress
            ? 'Tạm dừng'
            : 'Sẵn sàng';
      const status = get('.az-phase');
      if (status.textContent !== phase) status.textContent = phase;
      play.textContent = timer
        ? 'Tạm dừng'
        : finished
          ? 'Chạy lại'
          : progress
            ? 'Tiếp tục'
            : 'Chạy';
      step.disabled = finished;
      get('[data-value=seen]').textContent = progress;
      get('[data-value=length]').textContent = ok ? result.path.length - 1 + ' bước' : '—';
      [item.f, item.g, item.h].forEach((v, k) => (numbers[k].textContent = v));
      const note = get('.az-explain');
      const lowerBound = result.visits[0].h;
      if (ok) {
        const detour = item.g - lowerBound;
        note.textContent = detour
          ? `Nếu bỏ qua tường, chỉ cần ${lowerBound} bước. Đi vòng qua tường mất thêm ${detour} bước.`
          : `Đường ngắn nhất dài ${item.g} bước, đúng bằng khoảng cách Manhattan giữa hai điểm.`;
      } else if (finished) {
        note.textContent = 'Đã xét hết các ô có thể đi tới. Thử mở một lối qua tường.';
      } else if (!progress) {
        note.textContent = `Bỏ qua tường, cần ít nhất ${lowerBound} bước để đi từ điểm đầu tới đích.`;
      } else {
        const cellName = String.fromCharCode(65 + col(item.i)) + (row(item.i) + 1);
        note.textContent = `Ô ${cellName} · Đã đi ${item.g} bước, còn ít nhất ${item.h} bước đến đích.`;
      }
      if (!interactive) help.textContent = 'Mỗi bước đi ngang hoặc dọc qua một ô.';
      else help.textContent = tips[tool];
    }
    function stop() {
      clearTimeout(timer);
      timer = 0;
    }
    function reset() {
      stop();
      progress = 0;
      result = solve(board);
      chart.map(board);
      describe();
      paint();
      if (link)
        window.AILabEngines.share(link, {
          group: 'graph',
          picks: ['a-star'],
          board,
          numbered: false,
        });
    }
    function tick() {
      stop();
      if (progress < result.visits.length) progress++;
      if (!done()) timer = setTimeout(tick, Math.max(18, delay / +rate.value));
      paint();
    }
    function pause() {
      if (timer) {
        stop();
        paint();
      }
    }
    on(play, 'click', () => {
      if (timer) {
        pause();
        return;
      }
      if (done()) progress = 0;
      tick();
    });
    on(step, 'click', () => {
      stop();
      if (!done()) progress++;
      paint();
    });
    on(act('reset'), 'click', reset);
    on(rate, 'change', () => {
      if (timer) {
        stop();
        timer = setTimeout(tick, Math.max(18, delay / +rate.value));
      }
    });
    on(act('clear'), 'click', () => {
      board.cells.fill(1);
      reset();
    });
    on(act('sample'), 'click', () => {
      board = sample();
      focus = board.start;
      reset();
    });
    root.querySelectorAll('[data-tool]').forEach((button) =>
      on(button, 'click', () => {
        tool = button.dataset.tool;
        root
          .querySelectorAll('[data-tool]')
          .forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
        help.textContent = tips[tool];
      }),
    );
    function edit(i, brush) {
      if (i === board.start || i === board.goal) return;
      if (brush === 'goal' || brush === 'start') {
        if (!board.cells[i]) return;
        board[brush] = i;
      } else {
        const next = brush === 'erase' ? 1 : 0;
        if (board.cells[i] === next) return;
        board.cells[i] = next;
      }
      if (drag) {
        drag.changed = true;
        chart.map(board);
      } else reset();
    }
    function cell(e) {
      const r = view.getBoundingClientRect();
      const a = Math.floor((width * (e.clientX - r.left)) / r.width),
        b = Math.floor((height * (e.clientY - r.top)) / r.height);
      return a >= 0 && a < width && b >= 0 && b < height ? b * width + a : -1;
    }
    function stroke(e) {
      if (!drag || drag.id !== e.pointerId) return;
      const i = cell(e);
      if (i < 0 || i === drag.at) return;
      const at = drag.at;
      drag.at = i;
      const dx = col(i) - col(at),
        dy = row(i) - row(at);
      const n = Math.max(Math.abs(dx), Math.abs(dy));
      for (let j = 1; j <= n; j++)
        edit(
          Math.round(row(at) + (dy * j) / n) * width + Math.round(col(at) + (dx * j) / n),
          drag.brush,
        );
      focus = i;
      describe();
    }
    function end(e) {
      if (!drag || drag.id !== e.pointerId) return;
      if (e.type === 'pointerup') stroke(e);
      const changed = drag.changed;
      drag = null;
      if (changed) reset();
      else paint();
    }
    if (interactive) {
      view.classList.add('editable');
      on(view, 'pointerdown', (e) => {
        if (!e.isPrimary || e.button !== 0 || drag) return;
        const i = cell(e);
        if (i < 0) return;
        e.preventDefault();
        pause();
        view.setPointerCapture(e.pointerId);
        const brush =
          i === board.start
            ? 'start'
            : i === board.goal
              ? 'goal'
              : tool === 'wall' && !board.cells[i]
                ? 'erase'
                : tool;
        drag = { id: e.pointerId, at: i, brush, changed: false };
        chart.paint(result, 0);
        focus = i;
        edit(i, brush);
        describe();
      });
      on(view, 'pointermove', stroke);
      for (const event of ['pointerup', 'pointercancel', 'lostpointercapture'])
        on(view, event, end);
      on(view, 'keydown', (e) => {
        if (drag || e.altKey || e.metaKey || e.ctrlKey) return;
        switch (e.key) {
          case 'ArrowUp':
            if (row(focus) > 0) focus -= width;
            break;
          case 'ArrowDown':
            if (row(focus) < height - 1) focus += width;
            break;
          case 'ArrowLeft':
            if (col(focus) > 0) focus--;
            break;
          case 'ArrowRight':
            if (col(focus) < width - 1) focus++;
            break;
          case 'Enter':
          case ' ':
            edit(focus, tool === 'wall' && !board.cells[focus] ? 'erase' : tool);
            break;
          case 'Delete':
          case 'Backspace':
            edit(focus, 'erase');
            break;
          default:
            return;
        }
        e.preventDefault();
        describe();
      });
    }
    on(document, 'visibilitychange', () => {
      if (document.hidden) pause();
    });
    on(window, 'pagehide', pause);
    let observer;
    if ('IntersectionObserver' in window) {
      observer = new IntersectionObserver(([entry]) => {
        if (!entry.isIntersecting) pause();
      });
      observer.observe(root);
    }
    reset();
    return {
      destroy() {
        stop();
        observer?.disconnect();
        abort.abort();
        root.classList.remove('az-lab');
        root.replaceChildren(...saved);
      },
    };
  });
})();
