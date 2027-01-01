/* NVDUY 8.9.Last — chuyển giữa các mục công khai. Liên kết HTML vẫn hoạt động độc lập. */
(() => {
  'use strict';
  const assets = new URL('.', document.currentScript.src);
  const routes = new Map();
  const resources = new Map();
  const lab = 'lab.89r3.min.js', profile = '../css/profile.89f.min.css';
  const modules = {
    home:['../css/home.89f.min.css'], projects:['../css/projects.89f.min.css'], blog:['../css/notebook.89f.min.css'],
    lab:[lab,'../css/studio.89r3.min.css'], about:[profile], cv:[profile,'cv.89f.min.js']
  };
  const filters = {projects:['cat'], blog:['cat','series','q'], lab:['category']};
  const metadata = 'meta[name="description"],meta[name="robots"],meta[property^="og:"],meta[name^="twitter:"],link[rel="canonical"]';
  const cache = new Map(), pending = new Map();
  const ttl = 30000;
  const pageKey = url => url.pathname + url.search;

  // Bỏ tham số xác thực do hosting thêm ở lần mở đầu.
  function normalized(url) {
    const clean = new URL(url);
    clean.hash = '';
    if (/^[?]i=\d+$/.test(clean.search)) clean.search = '';
    return clean;
  }
  function section(url) {
    if (url.origin !== location.origin || url.username || url.password) return;
    const page = routes.get(url.pathname);
    if (!page || url.search.length > 300) return;
    for (const param of url.searchParams.keys()) {
      if (!filters[page]?.includes(param)) return;
    }
    return page;
  }
  function destination(event) {
    if (event.defaultPrevented || event.metaKey || event.ctrlKey || event.altKey || event.shiftKey) return;
    const link = event.target.closest?.('a[href]');
    if (!link || link.target || link.hasAttribute('download') || link.relList.contains('external')) return;
    const url = new URL(link.href);
    if (!section(url) || pageKey(normalized(url)) === pageKey(normalized(location.href))) return;
    return url;
  }

  // Chỉ nạp mô-đun đã định sẵn. Không chạy script lấy từ HTML trả về.
  function loadAsset(file) {
    if (file === lab && window.AILabEngines) return Promise.resolve();
    const css = file.endsWith('.css');
    const src = new URL(file,assets).href;
    if (!resources.has(src)) {
      const node = document.createElement(css ? 'link' : 'script');
      if (css) {
        node.rel = 'stylesheet';
        node.href = src;
      } else {
        node.async = false;
        node.src = src;
      }
      const ready = new Promise((resolve, reject) => {
        const timer = setTimeout(() => reject(new Error('Hết thời gian chờ tài nguyên')), 7000);
        node.onload = () => { clearTimeout(timer); resolve(); };
        node.onerror = () => { clearTimeout(timer); reject(new Error('Không nạp được tài nguyên')); };
      });
      // Cho phép tải lại nếu lần nạp trước mất kết nối.
      ready.catch(() => { resources.delete(src); node.remove(); });
      resources.set(src, ready);
      document.head.append(node);
    }
    return resources.get(src);
  }

  // Dùng template bất hoạt để không giữ canvas, bộ hẹn giờ hay sự kiện của trang cũ.
  function snapshot(doc, page) {
    const main = doc.querySelector('body > main#app');
    if (!main || doc.body.dataset.orbitPage !== page ||
        doc.body.dataset.shell !== document.body.dataset.shell) throw new Error('Khung trang đã thay đổi');
    const template = document.createElement('template');
    const copy = template.content.ownerDocument.importNode(main, true);
    copy.querySelectorAll('script').forEach(node => node.remove());
    template.content.append(copy);
    return {
      template, page, title:doc.title, time:Date.now(),
      meta:[...doc.head.querySelectorAll(metadata)].map(el => template.content.ownerDocument.importNode(el, true))
    };
  }
  function save(key, entry) {
    cache.delete(key);
    cache.set(key, entry);
    if (cache.size > 10) cache.delete(cache.keys().next().value);
    return entry;
  }
  function request(url) {
    url = normalized(url);
    const key = pageKey(url), page = section(url);
    const hit = cache.get(key);
    if (hit) {
      cache.delete(key);
      if (Date.now() - hit.time < ttl) {
        cache.set(key, hit);
        return Promise.resolve(hit);
      }
    }
    if (pending.has(key)) return pending.get(key);
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 7000);
    let reusable = false;
    const html = fetch(url, {
      mode:'same-origin', credentials:'same-origin', redirect:'error',
      signal:controller.signal, headers:{Accept:'text/html'}
    }).then(response => {
      if (!response.ok || !response.headers.get('content-type')?.includes('text/html')) throw new Error('Không nhận được nội dung');
      reusable = !/no-store/i.test(response.headers.get('cache-control') || '');
      return response.text();
    }).then(text => snapshot(new DOMParser().parseFromString(text,'text/html'), page));
    const ready = Promise.all([html, ...(modules[page] || []).map(loadAsset)])
      .then(([entry]) => reusable ? save(key, entry) : entry)
      .finally(() => {clearTimeout(timer); pending.delete(key);});
    pending.set(key, ready);
    return ready;
  }
  let lastMotion=-Infinity;
  function initPrefetch() {
    let hoverTimer;
    function hint(event) {
      clearTimeout(hoverTimer);
      const connection = navigator.connection;
      if (event.type==='pointerover') {
        if (event.pointerType!=='mouse') return;
        const link=event.target.closest('a[href]');
        if (!link || (document.activeElement?.id==='blogSearchInput' && link.matches('[data-filter]'))) return;
      }
      if (document.hidden || connection?.saveData || /2g/.test(connection?.effectiveType)) return;
      const url = destination(event);
      if (!url || event.button > 0) return;
      const warm = () => {
        // Không tải trước khi một liên kết lướt qua con trỏ đứng yên.
        if (event.type === 'pointerover' && performance.now()-lastMotion < 125) return;
        if (pending.size < 2) request(url).catch(() => {});
      };
      if (event.type === 'pointerover') {
        if (event.pointerType === 'mouse') hoverTimer = setTimeout(warm, 95);
      } else warm();
    }
    document.addEventListener('pointerover', hint, {passive:true});
    document.addEventListener('pointerout', () => clearTimeout(hoverTimer), {passive:true});
    document.addEventListener('pointerdown', hint, {passive:true});
    document.addEventListener('focusin', hint);
  }

  window.OrbitNavigation = function (mountPage) {
    routes.set(document.querySelector('#site-header .word81').pathname, 'home');
    document.querySelectorAll('#mobileDrawer a[data-section]').forEach(a => routes.set(a.pathname, a.dataset.section));
    let current = normalized(location.href);
    if (section(current) !== document.body.dataset.orbitPage || !window.fetch ||
        !window.AbortController || !history.pushState || !document.querySelector('main#app')) {
      mountPage();
      return;
    }
    for (const script of document.scripts) {
      // Khi script tĩnh bị lỗi mạng, lần khởi tạo sau được phép tải lại.
      if (!window.AILabEngines && script.src === new URL(lab, assets).href) continue;
      if (script.src) resources.set(script.src, Promise.resolve());
    }
    for (const style of document.querySelectorAll('link[rel="stylesheet"]')) {
      if (style.sheet) resources.set(style.href, Promise.resolve());
    }
    save(pageKey(current), snapshot(document, section(current)));
    let unmount = mountPage();
    let ticket = 0, transition;
    const header = document.getElementById('site-header');
    const logo = header.querySelector('.word81');
    const positions = new Map();
    let id = 0;
    function mark() {
      history.replaceState({...history.state, orbit:++id}, '');
      return id;
    }
    let active = mark();
    history.scrollRestoration = 'manual';
    function remember() {
      const y=window.scrollY;
      if (positions.get(active)===y) return;
      lastMotion=performance.now();
      positions.set(active,y);
      if (positions.size > 80) positions.delete(positions.keys().next().value);
    }
    function scroll(url, top) {
      const anchor = url.hash && document.getElementById(url.hash.slice(1));
      if (top == null && anchor) anchor.scrollIntoView({behavior:'instant'});
      else window.scrollTo({top:top ?? 0, behavior:'instant'});
    }
    // Mỗi lần lọc sẽ lấy lại đúng từ khóa từ URL, cả khi nhấn Quay lại.
    document.addEventListener('notebook:query', () => {
      const updated = normalized(location.href);
      if (section(updated) === 'blog') current = updated;
    });
    // Giữ nguyên thanh lọc khi đổi chủ đề hoặc chuỗi bài.
    function moveTopic(nav,previous,current){
      if(!previous||!current||previous===current||!current.animate)return;
      const activeInk=nav.querySelector('.topic-ink');
      const from=(activeInk||previous).getBoundingClientRect();
      if(activeInk){
        activeInk.getAnimations().forEach(a=>a.cancel());
        activeInk.parentElement.classList.remove('ink-moving');
        activeInk.remove();
      }
      const ink=document.createElement('i');
      ink.className='topic-ink v73';
      ink.setAttribute('aria-hidden','true');
      current.classList.add('ink-moving');
      current.append(ink);
      const to=ink.getBoundingClientRect();
      // Khi chủ đề xuống dòng, vạch mới mở ra tại chỗ để tránh lướt ngang chữ.
      const sameLine=Math.abs(from.bottom-to.bottom)<8;
      const motion=ink.animate([
        sameLine
          ? {transform:'translateX('+(from.left-to.left)+'px) scaleX('+(from.width/Math.max(1,to.width))+')'}
          : {transform:'scaleX(.2)',opacity:.25},
        {transform:'none',opacity:1}
      ],{duration:300,easing:'cubic-bezier(.2,.75,.22,1)'});
      motion.onfinish=()=>{
        current.classList.remove('ink-moving');
        ink.remove();
      };
    }
    function filterNotebook(current,next,saved){
      const topics=current.querySelector('.topics');
      const oldTopic=topics.querySelector('[aria-current]');
      const links='.topics a,.series-links a';
      const incoming=next.querySelectorAll(links);
      const focusRemoved=current.querySelector('.book-list').contains(document.activeElement);
      const maxY=Math.max(0,current.querySelector('.book-body').getBoundingClientRect().top+scrollY-
                        document.getElementById('site-header').getBoundingClientRect().bottom-14);
      const y=Number.isFinite(saved)?saved:Math.min(scrollY,maxY);
      current.querySelectorAll(links).forEach((link,i)=>{
        const updated=incoming[i];
        link.setAttribute('href',updated.getAttribute('href'));
        if (updated.title) link.title=updated.title;
        else link.removeAttribute('title');
        if(updated.hasAttribute('aria-current'))link.setAttribute('aria-current','page');
        else link.removeAttribute('aria-current');
      });
      const list=next.querySelector('#blogListContainer');
      current.querySelector('.search-row').replaceWith(next.querySelector('.search-row'));
      current.querySelector('#blogListContainer').replaceWith(list);
      const topic=topics.querySelector('[aria-current]');
      if(focusRemoved)topic?.focus({preventScroll:true});
      window.scrollTo({top:y,behavior:'instant'});

      moveTopic(topics,oldTopic,topic);
      if(!list.animate)return;
      const items=[...list.querySelectorAll('.book-heading,.book-description,.book-row:not([hidden]),#blogEmptyLive:not([hidden])')];
      revealItems(items);
    }
    function revealItems(items) {
      items.filter(el=>el.animate && el.getBoundingClientRect().top<innerHeight).forEach((el,i)=>{
        el.getAnimations().forEach(a=>{if(a.id==='filter-enter')a.cancel()});
        el.animate([{opacity:.22,transform:'translateY(8px)'},{opacity:1,transform:'translateY(0)'}],
          {id:'filter-enter',duration:320,delay:Math.min(i,4)*36,fill:'backwards',easing:'cubic-bezier(.18,.75,.23,1)'});
      });
    }
    // Chỉ thay kết quả, giữ thanh lọc và hỗ trợ mọi nhóm AI Lab từ cơ sở dữ liệu.
    function switchLab(from,to,saved) {
      const menu=from.querySelector('.topics');
      const previous=menu.querySelector('[aria-current]');
      const target=to.querySelector('.topics [aria-current]');
      const next=[...menu.querySelectorAll('a')].find(a=>a.href===target?.href);
      const grid=from.querySelector('.lab-grid'), updated=to.querySelector('.lab-grid');
      if(!next||!grid||!updated||!grid.children.length||!updated.children.length)return false;
      const lost=grid.contains(document.activeElement);
      const y=Number.isFinite(saved)?saved:Math.min(scrollY,Math.max(0,menu.getBoundingClientRect().top+scrollY-header.getBoundingClientRect().bottom-12));
      previous?.removeAttribute('aria-current');
      next.setAttribute('aria-current','page');
      grid.replaceWith(updated);
      if(lost)next.focus({preventScroll:true});
      window.scrollTo({top:y,behavior:'instant'});
      moveTopic(menu,previous,next);
      revealItems([...updated.querySelectorAll('.lab-card')]);
      return true;
    }
    // Giữ chi tiết dự án khi lọc.
    const workRows=new WeakMap();
    function switchWork(work,incoming,saved){
      const menu=work.querySelector('.work-head nav');
      const links=Array.from(menu.querySelectorAll('a'));
      const previous=menu.querySelector('[aria-current]');
      const target=incoming.querySelector('.work-head nav [aria-current]');
      const next=links.find(a=>a.getAttribute('href')===target.getAttribute('href'));
      const pos=Number.isFinite(saved)?saved:Math.min(scrollY,Math.max(0,menu.getBoundingClientRect().top+scrollY-112));
      const rows=workRows.get(work)||new Map();
      work.querySelectorAll('.work-case').forEach(el=>rows.set(el.id,el));
      workRows.set(work,rows);
      const keep=[...incoming.querySelectorAll('.work-case')].map(el=>rows.get(el.id)||el);
      const lostFocus=work.querySelector('.work-case:focus-within');
      work.querySelectorAll('.work-case').forEach(el=>el.remove());
      work.querySelector('.grid84').append(...keep);
      previous?.removeAttribute('aria-current');
      next?.setAttribute('aria-current','page');
      if(lostFocus)next?.focus({preventScroll:true});
      window.scrollTo({top:pos,behavior:'instant'});

      moveTopic(menu,previous,next);
      revealItems(keep);
    }

    function isFilter(entry,url){
      return !url.hash && ['projects','blog','lab'].includes(entry.page) &&
        entry.page===document.body.dataset.orbitPage && url.pathname===current.pathname;
    }
    function refreshFilter(page,live,incoming,saved) {
      const work = page==='projects';
      const selector = work ? '.work-page' : page==='lab' ? '.lab-list' : '.notebook';
      const from = live.querySelector(selector), to = incoming.querySelector(selector);
      if (!from || !to) return false;
      const links = work ? '.work-head nav a' : '.topics a,.series-links a';
      const oldLinks = [...from.querySelectorAll(links)], nextLinks = [...to.querySelectorAll(links)];
      if (!oldLinks.length || oldLinks.length!==nextLinks.length ||
          oldLinks.some((el,i)=>el.textContent.trim()!==nextLinks[i].textContent.trim())) return false;
      if(page==='lab')return switchLab(from,to,saved);
      if (work) {
        if (!to.querySelector('.work-case') || !from.querySelector('.work-case') ||
            !to.querySelector('.work-head nav [aria-current]')) return false;
        switchWork(from,to,saved);
      } else {
        if (!from.querySelector('.search-row') || !to.querySelector('.search-row') ||
            !from.querySelector('.book-list') || !to.querySelector('.book-list')) return false;
        filterNotebook(from,to,saved);
      }
      return true;
    }
    function show(entry, url, back) {
      const filter = isFilter(entry,url);
      if (!back) {
        remember();
        history.pushState({orbit:++id}, '', url);
      }
      active = history.state.orbit;
      current = normalized(url);
      unmount();
      const live = document.getElementById('app');
      const main = document.importNode(entry.template.content.firstElementChild, true);
      const kept = filter && refreshFilter(entry.page, live, main, back ? positions.get(active) : null);
      if (!kept) {
        main.classList.add('page-arrival');
        live.replaceWith(main);
      }
      document.title = entry.title;
      document.head.querySelectorAll(metadata).forEach(node => node.remove());
      for (const meta of entry.meta) document.head.append(meta.cloneNode(true));
      document.body.dataset.orbitPage = entry.page;
      document.body.classList.toggle('orbit-home', entry.page === 'home');
      for (const link of header.querySelectorAll('[data-section]')) {
        const selected = link.dataset.section === entry.page;
        link.classList.toggle('active', selected);
        if (selected) link.setAttribute('aria-current', 'page');
        else link.removeAttribute('aria-current');
      }
      if (entry.page === 'home') logo.setAttribute('aria-current', 'page');
      else logo.removeAttribute('aria-current');
      if (!kept) main.focus({preventScroll:true});
      unmount = mountPage();
      if (!kept) scroll(url, back ? positions.get(active) : null);
      header.classList.toggle('scrolled', window.scrollY > 20);
      window.dispatchEvent(new Event('orbit:render'));
    }

    function cancel() {
      ticket++;
      transition?.skipTransition();
      transition = null;
      header.classList.remove('loading-section');
      document.querySelector('main#app')?.removeAttribute('aria-busy');
    }
    async function go(url, back) {
      cancel();
      const token = ticket;
      const busy = setTimeout(() => {
        if (ticket !== token) return;
        header.classList.add('loading-section');
        document.getElementById('app').setAttribute('aria-busy','true');
      }, 110);
      try {
        const entry = await request(url);
        if (ticket !== token) return;
        clearTimeout(busy);
        header.classList.remove('loading-section');
        const render = () => {
          if (ticket === token) show(entry, url, back);
        };
        if (!isFilter(entry,url) && document.startViewTransition && !document.hidden) {
          transition = document.startViewTransition(render);
          // Một lần bấm kế tiếp có thể bỏ qua ảnh chuyển cảnh trước khi nó sẵn sàng.
          transition.ready.catch(() => {});
          transition.finished.catch(() => {}).finally(() => {
            if (ticket === token) transition = null;
          });
          await transition.updateCallbackDone;
        } else render();
      } catch {
        if (ticket !== token) return;
        // Trang lỗi, chuyển hướng, hết cookie hoặc cập nhật mã nguồn: để trình duyệt xử lý.
        if (back || location.href === url.href) location.reload();
        else location.assign(url.href);
      } finally {
        clearTimeout(busy);
        if (ticket === token) document.getElementById('app')?.removeAttribute('aria-busy');
      }
    }

    initPrefetch();
    document.addEventListener('click', event => {
      if (event.button !== 0 || event.defaultPrevented || event.metaKey || event.ctrlKey ||
          event.shiftKey || event.altKey) return;
      const link = event.target.closest?.('a[href]');
      if (!link || link.target || link.hasAttribute('download')) return;
      if (link.matches('.gallery84 .jump84')) {
        const summary=link.closest('.work-case').querySelector('.case-notes summary');
        if (!summary) return;
        event.preventDefault();
        cancel();
        if (!summary.parentElement.open || summary.parentElement.classList.contains('folding')) summary.click();
        summary.focus({preventScroll:true});
        const intro=summary.closest('.case-content');
        const target=summary.offsetTop-intro.offsetTop > innerHeight*.56 ? summary : intro;
        target.scrollIntoView({block:'start',behavior:'smooth'});
        return;
      }
      const url = destination(event);
      if (!url) {
        cancel();
        const here = new URL(link.href);
        if (header.contains(link) && !here.hash && section(here) && pageKey(here) === pageKey(current) &&
            pageKey(normalized(location.href)) === pageKey(current)) {
          event.preventDefault();
          if (location.hash) history.replaceState(history.state, '', here);
          document.getElementById('app').focus({preventScroll:true});
          window.scrollTo({top:0,behavior:'smooth'});
        }
        return;
      }
      event.preventDefault();
      go(url, false);
    });
    window.addEventListener('scroll', remember, {passive:true});
    window.addEventListener('popstate', event => {
      const url = new URL(location.href);
      if (pageKey(normalized(url)) === pageKey(current)) {
        cancel();
        active = event.state?.orbit ?? mark();
        if (positions.has(active)) scroll(url, positions.get(active));
        return;
      }
      if (!event.state?.orbit || !section(normalized(url))) { location.reload(); return; }
      go(url, true);
    });
    window.addEventListener('pagehide', () => {
      cancel();
      history.scrollRestoration = 'auto';
    });
    window.addEventListener('pageshow', event => {
      if (event.persisted) history.scrollRestoration = 'manual';
    });
  };
  window.OrbitNavigation.loadLab = () => loadAsset(lab);
})();
