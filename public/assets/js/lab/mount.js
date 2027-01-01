(() => {
  function mount(signal) {
    document.querySelectorAll('[data-lab]:not([data-preview])').forEach(root => {
      let reserve,config,started=false;
      try { config=JSON.parse(root.dataset.config); }
      catch {root.textContent='Cấu hình mô phỏng chưa hợp lệ.';return}
      const activate=async()=>{
        if(started || signal.aborted)return;
        started=true;
        root.setAttribute('aria-busy','true');
        const buttons=[...root.querySelectorAll('button[data-act]:enabled')];
        buttons.forEach(b=>b.disabled=true);
        try {
          if(!window.AILabEngines)await window.OrbitNavigation.loadLab();
          if(signal.aborted || !root.isConnected)return;
          reserve?.remove();
          buttons.forEach(b=>b.disabled=false);
          AILabEngines.mount(root,root.dataset.engine,config);
          signal.addEventListener('abort',()=>AILabEngines.unmount(root),{once:true});
        }catch{
          if(signal.aborted)return;
          started=false;
          buttons.forEach(b=>b.disabled=false);
          const retry=document.createElement('button');
          retry.type='button';retry.className='btn btn-secondary';
          retry.textContent='Thử tải lại mô phỏng';
          retry.onclick=()=>{retry.remove();activate()};
          root.querySelector('.sim-hint').replaceChildren(retry);
        }finally{root.removeAttribute('aria-busy')}
      };
      if(root.dataset.engine==='kmeans'&&root.closest('.portfolio')&&'IntersectionObserver' in window){
        // Chuẩn bị kích thước của thanh điều khiển trước khi vẽ biểu đồ.
        const cfg=config;
        root.querySelector('.sim-info').textContent='K = '+cfg.k+'  ·  '+cfg.points+' điểm  ·  Vòng 0';
        root.querySelector('.sim-hint').textContent='Màu cho biết tâm gần nhất. '+(cfg.interactive?'Chạm vào đồ thị để thêm điểm.':'');
        reserve=document.createElement('button');
        reserve.type='button';reserve.disabled=true;reserve.className='field-switch';
        reserve.textContent='Đường đồng mức';reserve.setAttribute('aria-hidden','true');
        root.querySelector('.sim-controls').append(reserve);
        // Tải mã trước, dựng canvas trong khoảng nghỉ hoặc ngay khi sắp cuộn tới.
        let idle=0,ready=false;
        const cancel=()=>{
          warm.disconnect();near.disconnect();
          if(idle)window.cancelIdleCallback?.(idle);
          idle=0;
        };
        function start(){
          if(ready||signal.aborted)return;
          ready=true;cancel();activate();
        }
        const warm=new IntersectionObserver(([entry])=>{
          if(!entry.isIntersecting||ready)return;
          warm.disconnect();
          if(navigator.connection?.saveData)return;
          window.OrbitNavigation.loadLab().then(()=>{
            if(ready||signal.aborted)return;
            if(window.requestIdleCallback)idle=requestIdleCallback(start,{timeout:550});
            else start();
          }).catch(()=>{}); // Khi đến gần, activate sẽ tự thử lại.
        },{rootMargin:'1500px 0px'});
        const near=new IntersectionObserver(([entry])=>{
          if(entry.isIntersecting)start();
        },{rootMargin:'500px 0px'});
        near.observe(root);warm.observe(root);
        signal.addEventListener('abort',cancel,{once:true});
      }else activate();
    });
  }
  document.addEventListener('orbit:mount', event => mount(event.detail));
})();
