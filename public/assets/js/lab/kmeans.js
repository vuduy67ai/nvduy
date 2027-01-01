/* Các đường đồng mức thể hiện mật độ điểm. Dùng lại bộ vẽ ở cả trang
   danh sách và mô phỏng, giữ nguyên tọa độ tính toán của thuật toán. */
(() => {
'use strict';
const palette = ['#34d399','#59bfff','#ad90ff','#ff6688','#efc245','#ed91e9','#94a0ff','#50d7d9'];
const W=900, H=420, TAU=2*Math.PI;
const dist=(a,b)=>(a.x-b.x)**2+(a.y-b.y)**2;
const manhattan=(a,b)=>Math.abs(a.x-b.x)+Math.abs(a.y-b.y);
function nearest(p,centers,med=false) {
  const measure=med?manhattan:dist;
  let i=0;
  for(let j=1;j<centers.length;j++) if(measure(p,centers[j])<measure(p,centers[i])) i=j;
  return i;
}

// Lấy mẫu mật độ Gauss trên lưới, nội suy tuyến tính các giao điểm với từng mức.
function contours(group,spread) {
  const step=7.5, nx=W/step+1, ny=H/step+1;
  const density=new Float32Array(nx*ny);
  const reach=3.6*spread, q=-.5/(spread*spread);
  let peak=0;
  // exp(a + b) = exp(a) * exp(b). Tính một lần cho mỗi cột rồi dùng lại.
  const gx=new Float64Array(nx);
  for(const p of group) {
    const x0=Math.max(0,Math.floor((p.x-reach)/step)), x1=Math.min(nx,Math.ceil((p.x+reach)/step));
    const y0=Math.max(0,Math.floor((p.y-reach)/step)), y1=Math.min(ny,Math.ceil((p.y+reach)/step));
    for(let x=x0;x<x1;x++)gx[x]=Math.exp((p.x-x*step)**2*q);
    for(let y=y0;y<y1;y++){
      const gy=Math.exp((p.y-y*step)**2*q);
      for(let x=x0,k=y*nx+x0;x<x1;x++,k++){
        density[k]+=gx[x]*gy;
        peak=Math.max(peak,density[k]);
      }
    }
  }
  if(!peak) return [];
  return [.025,.063,.128,.224,.36,.52,.7,.86].map(f=>{
    const path=new Path2D(),level=f*peak;
    for(let y=0;y<ny-1;y++) for(let x=0;x<nx-1;x++) {
      const i=y*nx+x, a=density[i], b=density[i+1], c=density[i+nx+1], d=density[i+nx];
      if(level<=Math.min(a,b,c,d) || level>Math.max(a,b,c,d)) continue;
      const coords=[];
      if((a>=level)!==(b>=level)) coords.push(x+(level-a)/(b-a),y);
      if((b>=level)!==(c>=level)) coords.push(x+1,y+(level-b)/(c-b));
      if((d>=level)!==(c>=level)) coords.push(x+(level-d)/(c-d),y+1);
      if((a>=level)!==(d>=level)) coords.push(x,y+(level-a)/(d-a));
      if(coords.length===8 && ((a+b+c+d)/4>=level)!==(a>=level)) coords.push(...coords.splice(0,2));
      for(let j=0;j<coords.length;j+=4) {
        path.moveTo(coords[j]*step,coords[j+1]*step);
        path.lineTo(coords[j+2]*step,coords[j+3]*step);
      }
    }
    return path;
  });
}

// Lớp điểm và đường đồng mức chỉ thay đổi khi dữ liệu, khổ hoặc màu thay đổi.
function createPainter(){
  // Các điểm không đổi tọa độ. Chỉ cần tính lại đường mức khi thành viên cụm thay đổi.
  const cache=[];
  function lines(group,spread,i) {
    const last=cache[i];
    if(last && last.spread===spread && last.group.length===group.length &&
       group.every((point,index)=>point.x===last.group[index].x && point.y===last.group[index].y)) return last.paths;
    const paths=contours(group,spread);
    cache[i]={group,spread,paths};
    return paths;
  }
  return (layer,{groups,colors,showLines,dark,matrix,r,px,s,shadows})=>{
    layer.setTransform(...matrix);
    layer.lineCap='round';
    groups.forEach((group,i)=>{
      if(!group.length) return;
      const mx=group.reduce((a,p)=>a+p.x,0)/group.length;
      const my=group.reduce((a,p)=>a+p.y,0)/group.length;
      const color=colors[i];
      const spread=groups.length<5?43:31;
      if(showLines) {
        const glow=layer.createRadialGradient(mx,my,0,mx,my,spread*4.6);
        glow.addColorStop(0,color+(dark?'48':'50'));
        glow.addColorStop(.6,color+'18');
        glow.addColorStop(1,color+'00');
        layer.fillStyle=glow;
        const range=spread*4.6;
        const left=Math.max(0,mx-range),top=Math.max(0,my-range);
        layer.fillRect(left,top,Math.min(W,mx+range)-left,Math.min(H,my+range)-top);
        layer.strokeStyle=color;
        layer.lineWidth=.88*px;
        lines(group,spread,i).forEach((path,j)=>{
          layer.globalAlpha=(dark ? .135 : .24)+j*.041;
          layer.stroke(path);
        });
      }
      layer.globalAlpha=1;
      // Vẽ mẫu một lần cho mỗi màu và dùng lại cả viền lẫn quầng sáng.
      const size=Math.ceil((r+1.4*px+(shadows?9*px:0))*s);
      const stamp=typeof document==='undefined'
        ?new OffscreenCanvas(2*size,2*size):document.createElement('canvas');
      if(stamp.width!==2*size || stamp.height!==2*size)stamp.width=stamp.height=2*size;
      const dot=stamp.getContext('2d');
      if(shadows){dot.shadowColor=color;dot.shadowBlur=4*px*s}
      dot.fillStyle=color;dot.strokeStyle=dark?'#fffc':'#19132188';dot.lineWidth=.8*px*s;
      dot.beginPath();dot.arc(size,size,r*s,0,TAU);dot.fill();dot.stroke();
      const radius=size/s;
      for(const p of group)layer.drawImage(stamp,p.x-radius,p.y-radius,2*radius,2*radius);

    });
  };
}

// Dùng chính tệp JS cùng nguồn đã nạp, không cần URL blob hay thư viện ngoài.
if(typeof document==='undefined'){
  const draw=createPainter();
  let buf;
  self.onmessage=({data})=>{
    if(!buf)buf=new OffscreenCanvas(data.w,data.h);
    if(buf.width!==data.w)buf.width=data.w;
    if(buf.height!==data.h)buf.height=data.h;
    draw(buf.getContext('2d'),data);
    const image=buf.transferToImageBitmap();
    self.postMessage(image,[image]);
  };
  return;
}
const source=document.currentScript?.src;
function makePlot(canvas,ink) {
  const ctx=canvas.getContext('2d');
  let worker,deadline,idle,busy,queued,field,previous,prior,fallback,frame=0,generation=0;
  let supported=!!(source && window.Worker && window.OffscreenCanvas && OffscreenCanvas.prototype.transferToImageBitmap);
  const stopWorker=()=>{
    clearTimeout(deadline);clearTimeout(idle);
    worker?.terminate();worker=null;
  };
  function local(job){
    fallback ||= createPainter();
    const bg=document.createElement('canvas');
    bg.width=job.data.w;bg.height=job.data.h;
    fallback(bg.getContext('2d'),job.data);
    job.show(bg);
  }
  function failed(event){
    event?.preventDefault();
    stopWorker();supported=false;
    const needed=queued||busy;
    queued=busy=null;
    if(needed && needed.ticket===generation)local(needed);
  }
  function submit(job){
    if(!supported)return local(job);
    if(busy){queued=job;return}
    busy=job;clearTimeout(idle);
    try{
      if(!worker){
        const current=worker=new Worker(source);
        current.onerror=current.onmessageerror=e=>{if(worker===current)failed(e)};
        current.onmessage=({data})=>{
          if(worker!==current){data.close();return}
          clearTimeout(deadline);
          const complete=busy;busy=null;
          if(complete.ticket===generation)complete.show(data);
          else data.close();
          if(queued){const next=queued;queued=null;submit(next)}
          else idle=setTimeout(stopWorker,8000);
        };
      }
      worker.postMessage(job.data);
      deadline=setTimeout(failed,2200);
    }catch{failed()}
  }
  function sameBackground(a,b){
    return a && a.w===b.w && a.h===b.h && a.dark===b.dark && a.px===b.px &&
      a.showLines===b.showLines && a.groups.length===b.groups.length &&
      b.groups.every((group,i)=>group.length===a.groups[i].length && group.every((point,j)=>point===a.groups[i][j]));
  }
  function plot(points,centers,from,duration,showLines=true,med=false,added=null,trace=false) {
    cancelAnimationFrame(frame);
    const ticket=++generation;
    queued=null;
    if(!canvas.clientWidth || !canvas.clientHeight) return;
    const dpr=Math.min(devicePixelRatio||1,1.85,Math.sqrt(1320000/(canvas.clientWidth*canvas.clientHeight)));
    const w=Math.round(canvas.clientWidth*dpr),h=Math.round(canvas.clientHeight*dpr);
    const upright=canvas.clientHeight>canvas.clientWidth*1.09;
    const s=upright?Math.min(h/W,w/H):Math.min(w/W,h/H), px=dpr/s;
    const matrix=upright?[0,s,-s,0,(w+H*s)/2,(h-W*s)/2]:[s,0,0,s,(w-W*s)/2,(h-H*s)/2];
    function projection(context){context.setTransform(...matrix)}
    const dark=document.documentElement.dataset.theme!=='light';
    const paper=dark?'#161616':'#ffffff';
    // Đủ tương phản trên nền giấy sáng. Giữ màu riêng do quản trị viên đặt.
    const colors=dark ? ink : ink.map((color,i)=>color===palette[i]
      ? ['#047857','#1668bc','#8761df','#d42c62','#ba7600','#b4329d','#4746ab','#037780'][i]
      : color);
    const groups=centers.map(()=>[]);
    for(const p of points) groups[p.label<0?nearest(p,centers,med):p.label].push(p);
    const r=Math.min(8,Math.max(3.7,3.65*px))*Math.min(1,Math.sqrt(120/points.length));
    const data={w,h,groups,colors,showLines,dark,matrix,r,px,s,shadows:dark&&points.length<150};
    if(sameBackground(previous,data))show(field);
    else submit({data,show,ticket});
    function show(bg){
      if(field!==bg)field?.close?.();
      field=bg;previous=data;
      // Chỉ tạo bộ đệm khi người dùng thêm điểm. Dùng khung đang thấy để chuyển tiếp cả khi nhấn liên tục.
      const entering=added && canvas.width===w && canvas.height===h;
      if(entering){
        if(!prior)prior=document.createElement('canvas');
        if(prior.width!==w||prior.height!==h){prior.width=w;prior.height=h}
        const saved=prior.getContext('2d');
        saved.clearRect(0,0,w,h);
        saved.drawImage(canvas,0,0);
      }
      if(w!==canvas.width || h!==canvas.height) {canvas.width=w;canvas.height=h;}
      const begin=performance.now();
      function paint(now) {
        const f=from ? Math.min(1,Math.max(0,(now-begin)/duration)):1;
        const ease=1-(1-f)**3;
        ctx.setTransform(1,0,0,1,0,0);
        ctx.clearRect(0,0,w,h);
        ctx.drawImage(field,0,0);
        projection(ctx);
        centers.forEach((target,i)=>{
          const start=from?.[i] || target;
          const x=start.x+(target.x-start.x)*ease, y=start.y+(target.y-start.y)*ease;
          const radius=Math.min(23,Math.max(13,11*px));
          const color=colors[i];
          // Đường chuyển tâm chỉ tồn tại trong một bước, cùng đồng hồ với phép nội suy.
          if(trace && f<1 && Math.hypot(target.x-start.x,target.y-start.y)>radius){
            ctx.save();ctx.strokeStyle=color;ctx.lineWidth=1.65*px;
            ctx.globalAlpha=.95*(1-f**3);ctx.setLineDash([4*px,4*px]);
            ctx.beginPath();ctx.moveTo(start.x,start.y);ctx.lineTo(x,y);ctx.stroke();
            ctx.setLineDash([]);ctx.beginPath();ctx.arc(start.x,start.y,3*px,0,TAU);ctx.stroke();
            ctx.restore();
          }
          ctx.strokeStyle=color;ctx.lineWidth=px;
          ctx.globalAlpha=dark ? .29 : .53;
          ctx.beginPath();
          for(const p of groups[i]) {ctx.moveTo(x,y);ctx.lineTo(p.x,p.y);}
          ctx.stroke();
          ctx.beginPath();ctx.arc(x,y,radius*(1.44+(1-ease)*.9),0,TAU);ctx.stroke();
          ctx.globalAlpha=1;
          ctx.fillStyle=paper;ctx.lineWidth=px*1.5;
          ctx.beginPath();ctx.arc(x,y,radius,0,TAU);ctx.fill();ctx.stroke();
          ctx.fillStyle=dark?'#ffffff':'#241c17';
          ctx.font='bold '+(radius*1.16)+'px monospace';
          ctx.textAlign='center';ctx.textBaseline='middle';
          if(upright){
            ctx.save();ctx.translate(x,y);ctx.rotate(-Math.PI/2);ctx.fillText(i+1,0,.7);ctx.restore();
          } else ctx.fillText(i+1,x,y+.7);
        });
        if(f<1) frame=requestAnimationFrame(paint);
      }
      paint(begin);
      if(entering){
        // Giữ nguyên thuật toán. Tính đường đồng mức một lần, dùng lại ảnh khi kết hợp hai khung.
        // Tách ảnh chuyển động khỏi nền tĩnh để bước tiếp theo có thể dùng lại nền.
        const next=document.createElement('canvas');
        next.width=w;next.height=h;
        const layer=next.getContext('2d');
        layer.drawImage(canvas,0,0);
        const color=colors[nearest(added,centers,med)];
        const start=performance.now();
        function enter(now){
          const t=Math.min(1,Math.max(0,(now-start)/360));
          const progress=t*t*(3-2*t);
          ctx.save();ctx.resetTransform();ctx.clearRect(0,0,w,h);
          if(t<1){
            ctx.globalAlpha=1-progress;ctx.drawImage(prior,0,0);
            ctx.globalCompositeOperation='lighter';
          }
          ctx.globalAlpha=progress;ctx.drawImage(next,0,0);
          ctx.restore();
          if(t>=1){frame=0;prior=null;return}
          const ease=1-(1-t)**3;
          ctx.save();projection(ctx);
          ctx.fillStyle=color;ctx.strokeStyle=color;
          ctx.globalAlpha=1-progress;
          ctx.beginPath();ctx.arc(added.x,added.y,r*(.2+.95*ease),0,TAU);ctx.fill();
          ctx.globalAlpha=.72*(1-t)**1.5;ctx.lineWidth=1.3*px;
          ctx.beginPath();ctx.arc(added.x,added.y,r+px*(2+16*ease),0,TAU);ctx.stroke();
          ctx.restore();
          frame=requestAnimationFrame(enter);
        }
        enter(start);
      }
    }
  }
  return {plot,destroy(){
    generation++;stopWorker();cancelAnimationFrame(frame);
    field?.close?.();field=prior=queued=busy=previous=fallback=null;
  }};
}

// Bộ điểm cố định ở trang danh sách.
document.addEventListener('orbit:mount', ({detail:signal}) => {
  document.querySelectorAll('canvas.cluster-preview').forEach(canvas=>{
    const {plot,destroy}=makePlot(canvas,palette);
    const centers=[{x:169,y:256},{x:441,y:146},{x:731,y:244}];
    const points=Array.from({length:69},(_,n)=>{
      const label=n%3,c=centers[label],a=n*2.40,u=31+81*(.5+.5*Math.cos(n*1.97));
      return {x:c.x+u*Math.cos(a),y:c.y+u*Math.sin(a)*.83+19*Math.cos(a*3.1),label};
    });
    function render(){plot(points,centers);}
    const resize = new ResizeObserver(render);
    const theme = new MutationObserver(render);
    resize.observe(canvas);
    signal.addEventListener('abort', () => {
      resize.disconnect();
      theme.disconnect();
      destroy();
    }, {once:true});
    theme.observe(document.documentElement,{attributes:true,attributeFilter:['data-theme']});
  });
});

// Phép gán và dời tâm Lloyd. Tọa độ độc lập với kích thước màn hình.
AILabEngines.register('kmeans', (root, cfg) => {
  const canvas = root.querySelector('canvas');
  const info = root.querySelector('.sim-info');
  const hint = root.querySelector('.sim-hint');
  const options = root.querySelector('.sim-options');
  const stage = root.querySelector('.sim-stage');
  const controls = root.querySelector('.sim-controls');
  const play = root.querySelector('[data-act="play"]');
  const step = root.querySelector('[data-act="step"]');
  const reset = root.querySelector('[data-act="reset"]');
  const colors = palette.map((v,i)=>cfg.colors?.[i] || v);
  const chart=makePlot(canvas,colors);
  let points, centers, round, sse, done, timer;
  const abort = new AbortController();
  function on(el, type, fn) { el.addEventListener(type,fn,{signal:abort.signal}); }
  const detailed=!!root.closest('.lab-detail');
  const contents=document.querySelector('.lab-toc strong');
  let medians=false;
  const bar=document.createElement('div');
  bar.className='v73 lab-toolbar';
  const expandIcon='<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 4H4v5m11-5h5v5M4 15v5h5m6 0h5v-5"/></svg>';
  bar.innerHTML='<div class="methods" role="group" aria-label="Chọn thuật toán"><button type="button" aria-pressed="true">K-Means</button><button type="button" aria-pressed="false">K-Medians</button></div><button type="button" class="enlarge" title="Toàn màn hình" aria-label="Toàn màn hình">'+expandIcon+'</button>';
  const note=document.createElement('p');
  note.className='v73 method-note';
  const [meanBtn,medianBtn,expand]=bar.querySelectorAll('button');
  const metric=document.createElement('div');
  metric.className='v73 lab-stats';
  metric.innerHTML=['Số cụm','Số điểm','Vòng lặp','SSE'].map(l=>'<span>'+l+'<strong></strong></span>').join('');
  const readings=[...metric.querySelectorAll('strong')];
  const phase=document.createElement('strong');
  function updatePhase(){
    if(!detailed)return;
    phase.textContent=done?'Đã hội tụ':play.classList.contains('running')?'Đang chạy':round?'Tạm dừng':'Sẵn sàng';
  }
  if(detailed){
    const board=document.createElement('div'),panel=document.createElement('div');
    board.className='board87';panel.className='panel87';
    phase.className='phase87';
    board.append(bar,stage,controls,hint);
    panel.append(phase,metric,options,note);
    root.prepend(board,panel);
    root.setAttribute('aria-label','Mô phỏng phân cụm');
    root.setAttribute('role','region');
  }
  function syncMode(){
    if(!detailed)return;
    meanBtn.setAttribute('aria-pressed',String(!medians));
    medianBtn.setAttribute('aria-pressed',String(medians));
    if(contents)contents.textContent=medians?'Nguyên lý K-Medians':'Nguyên lý K-Means';
    readings[3].parentNode.firstChild.data=medians?'Tổng L1':'SSE';
    note.textContent=medians?'K-Medians dùng trung vị theo từng trục và tổng khoảng cách Manhattan. Các điểm ở xa ít ảnh hưởng đến vị trí tâm hơn.':'K-Means lấy trung bình các điểm làm tâm cụm. SSE là tổng bình phương khoảng cách từ từng điểm đến tâm cụm của nó.';
  }
  function choose(useMedian){
    if(medians===useMedian)return;
    medians=useMedian;
    syncMode();restart();
  }
  function medianOf(set,axis){
    const sorted=set.map(p=>p[axis]).sort((a,b)=>a-b);
    const n=sorted.length;
    return (sorted[(n-1)>>1]+sorted[n>>1])/2;
  }
  function animatedChange(){
    if(!canvas.animate)return;
    canvas.animate([{opacity:.55},{opacity:1}],{duration:260,easing:'ease-out'});
  }
  const drawState=()=>{
    root.classList.toggle('converged',done);
    if(!detailed)return;
    const counts=[+k.value,points.length,round,sse===null?'—':Math.round(sse).toLocaleString('vi-VN')];
    readings.forEach((el,i)=>{
      if(el.textContent===String(counts[i]))return;
      el.textContent=counts[i];
      if(el.animate){
        el.getAnimations().forEach(anim=>anim.cancel());
        el.animate([{opacity:.42,transform:'translateY(.24em)',color:'var(--brand-ink)'},{opacity:1,transform:'none',color:'var(--text)'}],{duration:235,easing:'ease-out'});
      }
    });
    updatePhase();
  };
  let fallback=false;
  function expanded(){return document.fullscreenElement===root||fallback}
  function sizeChange(){
    const full=expanded();
    document.documentElement.classList.toggle('lab-lock',fallback);
    root.classList.toggle('lab-focus',full);
    expand.title=full?'Thu nhỏ':'Toàn màn hình';
    expand.setAttribute('aria-label',expand.title);
    expand.innerHTML=full?expandIcon.replace('M9 4H4v5m11-5h5v5M4 15v5h5m6 0h5v-5','M4 9h5V4m6 0v5h5M4 15h5v5m6 0v-5h5'):expandIcon;
    if(root.isConnected)expand.focus({preventScroll:true});
  }
  function closeLab(){
    if(document.fullscreenElement===root)document.exitFullscreen().catch(()=>{});
    if(fallback){fallback=false;sizeChange()}
  }
  if(detailed){
    on(meanBtn,'click',()=>choose(false));
    on(medianBtn,'click',()=>choose(true));
    on(expand,'click',async()=>{
      if(expanded()){closeLab();return}
      try{
        if(!document.fullscreenEnabled||!root.requestFullscreen)throw Error();
        await root.requestFullscreen();
      }catch(_){
        if(abort.signal.aborted)return;
        fallback=true;sizeChange();
      }
    });
    on(document,'fullscreenchange',sizeChange);
    on(document,'keydown',event=>{
      if(!fallback)return;
      if(event.key==='Escape')closeLab();
      if(event.key==='Tab'){
        const items=[...root.querySelectorAll('button:not(:disabled),select')];
        const first=items[0],last=items.at(-1);
        if((event.shiftKey&&document.activeElement===first)||(!event.shiftKey&&document.activeElement===last)){
          event.preventDefault();(event.shiftKey?last:first).focus();
        }
      }
    });
    syncMode();
  }

  options.replaceChildren();
  function select(text, values, selected, update) {
    const label = document.createElement('label');
    label.textContent = text;
    const el = document.createElement('select');
    for (const n of values) el.add(new Option(String(n), String(n), false, n === selected));
    label.append(el); options.append(label);
    on(el,'change',update);
    return el;
  }
  const k = select('Số cụm', [2,3,4,5,6,7,8],cfg.k, restart);
  const speed = select('Mỗi bước (ms)', [...new Set([250,750,1500,cfg.speed])].sort((a,b)=>a-b),cfg.speed,()=>{
    if(timer){clearTimeout(timer);timer=setTimeout(start,+speed.value)}
    if(speed.animate)speed.animate([{borderColor:'var(--ember)'},{borderColor:'var(--border-strong)'}],{duration:380});
  });
  function sample() {
    const count = +k.value;
    const groups = count===3 ? [{x:177,y:253},{x:448,y:143},{x:721,y:255}] : Array.from({length:count}, (_,i)=>({
      x:450+310*Math.cos(i*2*Math.PI/count+.25),
      y:210+120*Math.sin(i*2*Math.PI/count+.25)
    }));
    return Array.from({length:cfg.points},(_,i)=>{
      const g = groups[i%count];
      const jitter = ()=>(Math.random()+Math.random()+Math.random()-1.5);
      return {x:Math.max(17,Math.min(W-17,g.x+115*jitter())),
              y:Math.max(17,Math.min(H-17,g.y+82*jitter())), label:-1};
    });
  }
  const mapButton=document.createElement('button');
  mapButton.className='field-switch';
  mapButton.type='button';
  mapButton.setAttribute('aria-pressed','true');
  mapButton.textContent='Đường đồng mức';
  mapButton.title='Bật hoặc tắt các đường biểu diễn mật độ điểm';
  if(detailed) {
    mapButton.setAttribute('aria-label','Đường đồng mức');
    mapButton.innerHTML='<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M3 13C1 7 8 1 14 3c6 2 9 5 7 10s-5 9-10 8-6-3-8-8Z"/><path d="M7 12c-2-4 4-7 8-5s3 7 0 9-6 1-8-4Z"/><circle cx="12" cy="12" r="1"/></svg><span>Đường đồng mức</span>';
    expand.before(mapButton);
  } else controls.append(mapButton);
  on(mapButton,'click',()=>{
    mapButton.setAttribute('aria-pressed',String(mapButton.getAttribute('aria-pressed')!=='true'));
    sharePoints();draw();animatedChange();
  });
  const out=root.closest('.lab-detail,.lab-feature')?.querySelector('[data-lab-out="kmeans"]');
  function sharePoints(){
    if(!out)return;
    if(detailed)out.querySelector('[data-out-label]').textContent='Mở '+(medians?'K-Medians':'K-Means')+' trên NVDUY LAB';
    // Giữ tỉ lệ hai trục khi đổi miền tọa độ từ 900 × 420 sang hệ trục chuẩn hóa.
    const round=n=>Math.round(n*1e5)/1e5;
    AILabEngines.share(out,{group:'cluster',picks:['k-means'],
      settings:{k:+k.value,median:medians,rate:0.3,steps:60,curvature:1,target:1},
      data:{points:points.map(p=>({x:round((p.x-W/2)/90),y:round((H/2-p.y)/90),label:0})),query:{x:0,y:0}},
      guides:mapButton.getAttribute('aria-pressed')==='true'});
  }
  function pause() {
    clearTimeout(timer); timer = null;
    play.classList.remove('running'); play.textContent = done?'Chạy lại':'Chạy';updatePhase();
  }
  function restart() {
    const old=centers;
    round=0; done=false; sse=null; pause();
    if (step) step.disabled=false;
    points.forEach(p=>p.label=-1);
    centers = points.slice(0,+k.value).map(p=>({x:p.x,y:p.y}));
    sharePoints();draw(old);if(old)animatedChange();
  }
  function advance() {
    if (done) return;
    const sets=medians?centers.map(()=>[]):null;
    const sums = centers.map(()=>({x:0,y:0,n:0}));
    let changed=false;
    for (const p of points) {
      const index=nearest(p,centers,medians);
      if(medians)sets[index].push(p);
      if (index!==p.label) changed=true;
      p.label=index;
      const sum=sums[index];
      sum.x+=p.x; sum.y+=p.y; sum.n++;
    }
    const before = centers;
    centers = sums.map((s,i)=>!s.n?centers[i]:medians?{x:medianOf(sets[i],"x"),y:medianOf(sets[i],"y")}:{x:s.x/s.n,y:s.y/s.n});
    sse = points.reduce((acc,p)=>acc+(medians?manhattan:dist)(p,centers[p.label]),0);
    round++;
    done = !changed;
    if (done) { pause(); if (step) step.disabled=true; }
    draw(before);
  }
  function start() {
    if (done) restart();
    play.classList.add('running'); play.textContent='Tạm dừng';
    function tick() {
      advance();
      if (!done) timer=setTimeout(tick,+speed.value);
    }
    tick();
  }
  function draw(before,added=null) {
    if (!points || !canvas.clientWidth) return;
    chart.plot(points,centers,before,Math.min(460,+speed.value*.86),mapButton.getAttribute('aria-pressed')==='true',medians,added,round>0);
    drawState();
    info.textContent = [done?'Đã hội tụ':'K = '+k.value,points.length+' điểm','Vòng '+round,
      sse===null?'':(medians?'Tổng L1 ':'SSE ')+Math.round(sse).toLocaleString('vi-VN')].filter(Boolean).join('  ·  ');
    hint.textContent = (done?'Đã hội tụ. ':'')+(round ? 'Các số đánh dấu tâm cụm. ' : 'Màu cho biết tâm gần nhất. ')+(cfg.interactive?
      (points.length>=500?'Đã đạt 500 điểm. Đặt lại để tạo mẫu mới.':'Chạm vào đồ thị để thêm điểm.'):'');
  }
  function add(x,y) {
    if (points.length>=500) return;
    done=false;pause();if(step) step.disabled=false;
    const added={x,y,label:-1};
    points.push(added);
    if(points.length>=500)extra.disabled=true;
    if(round>0)points.forEach(p=>p.label=-1);
    sse=null;round=0;sharePoints();draw(null,added);
  }
  // Dùng chung phép đổi tọa độ khi rê chuột và thêm điểm.
  function coords(e){
    const rect=canvas.getBoundingClientRect();
    const upright=rect.height>rect.width*1.09;
    const scale=upright?Math.min(rect.height/W,rect.width/H):Math.min(rect.width/W,rect.height/H);
    const dx=e.clientX-rect.left-rect.width/2,dy=e.clientY-rect.top-rect.height/2;
    const x=(upright?dy:dx)/scale+W/2;
    const y=(upright?-dx:dy)/scale+H/2;
    return x>0 && x<W && y>0 && y<H ? {x,y} : null;
  }
  const readout=document.createElement('span');
  readout.className='xy89';readout.hidden=true;readout.setAttribute('aria-hidden','true');
  stage.append(readout);
  let readFrame=0,position;
  const clearCoord=()=>{
    cancelAnimationFrame(readFrame);readFrame=0;readout.hidden=true;
  };
  on(canvas,'pointermove',e=>{
    if(e.pointerType==='touch')return;
    position=e;
    if(!readFrame)readFrame=requestAnimationFrame(()=>{
      readFrame=0;
      const point=coords(position);
      readout.hidden=!point;
      if(point){
        const value='x '+Math.round(point.x)+'  ·  y '+Math.round(point.y);
        if(readout.textContent!==value)readout.textContent=value;
      }
    });
  });
  on(canvas,'pointerleave',clearCoord);on(canvas,'pointercancel',clearCoord);
  on(window,'blur',clearCoord);
  let extra;
  if (cfg.interactive) {
    canvas.style.cursor='crosshair';
    on(canvas,'click',e=>{
      const point=coords(e);
      if(point)add(point.x,point.y);
    });
    extra=document.createElement('button');
    extra.type='button';extra.className='btn btn-secondary';extra.textContent='Thêm điểm';
    options.append(extra); on(extra,'click',()=>add(20+Math.random()*860,20+Math.random()*380));
  }
  on(play,'click',()=>timer?pause():start());
  if (step) on(step,'click',()=>{pause();advance();});
  on(reset,'click',()=>{
    k.value=cfg.k;speed.value=cfg.speed;
    if(extra)extra.disabled=false;
    points=sample();restart();
  });
  on(document,'visibilitychange',()=>{if (document.hidden) pause();});
  if('IntersectionObserver' in window){
    const visit=new IntersectionObserver(([entry])=>{if(!entry.isIntersecting&&timer)pause()});
    visit.observe(root);abort.signal.addEventListener('abort',()=>visit.disconnect(),{once:true});
  }
  let lastSize='';
  const resize=new ResizeObserver(()=>{
    const key=canvas.clientWidth+'x'+canvas.clientHeight;
    if (key!==lastSize) { lastSize=key;draw(); }
  });
  const theme=new MutationObserver(()=>draw());
  resize.observe(canvas);
  theme.observe(document.documentElement,{attributes:true,attributeFilter:['data-theme']});
  points=sample();restart();
  lastSize=canvas.clientWidth+'x'+canvas.clientHeight;
  return { destroy() {
    clearCoord();readout.remove();
    closeLab();pause();chart.destroy();mapButton.remove();abort.abort();resize.disconnect();theme.disconnect();canvas.style.cursor='';
    if(detailed){
      controls.append(options);
      root.replaceChildren(stage,controls,hint);
      root.classList.remove('lab-focus','converged');
    }
  }};
});

})();
