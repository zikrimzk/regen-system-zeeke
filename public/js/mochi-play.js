/* Local play shared by the workspace and the public Mochi preview. */
window.MochiPlay = (() => {
  const moves = [
    ['wave','Hai! Ingat saya tak nampak awak scroll tadi?','Hi! I saw you scroll past.','Hai! Saya nampak awak lalu tadi.'],
    ['hop','Boing! Parkour level: satu Mochi.','Boing! That’s one small hop for Mochi.','Boing! Tinggi tak saya lompat?'],
    ['laugh','Hehehe geli lah! Okay, my turn to kacau awak.','Hehehe, that tickles! My turn to bother you.','Hehehe, geli lah! Giliran saya kacau awak.'],
    ['dance','Tiny dance break. Shh, jangan bagitahu resume tu.','Tiny dance break. Don’t tell the resume.','Rehat menari kejap. Jangan beritahu resume tu.'],
    ['yarn','Eh benang! Come back sini, Mochi belum menang!','Come back, yarn! I haven’t won yet.','Eh benang! Datang balik, Mochi belum menang!'],
    ['climb','Tinggi sikit je… okay siapa nak tolong Mochi turun?','Just a bit higher… wait, how do I get down?','Tinggi sikit lagi… siapa nak tolong Mochi turun?'],
    ['purr','Prrr… Mochi suka bila awak datang teman.','Prrr… I like it when you keep me company.','Prrr… Mochi suka bila awak teman.'],
    ['sneak','Jangan pandang. Mochi tengah buat stealth mission.','Don’t look. I’m on a stealth mission.','Jangan pandang. Mochi tengah menyelinap.'],
  ];
  const idleMoves = [
    moves[4], moves[5], moves[7],
    ['sleep','Power nap dulu… jangan curi snack Mochi.','Power nap. Please guard my snacks.','Tidur kejap… tolong jaga snek Mochi.'],
    moves[6], moves[3],
  ];
  const activities=window.MochiActivities?.moves??[];
  const clips=new WeakMap();
  const lowMotion=matchMedia('(prefers-reduced-motion: reduce)');
  function visibleViewport() {
    const viewport=window.visualViewport;
    const left=viewport?.offsetLeft??0, top=viewport?.offsetTop??0;
    const {clientWidth,clientHeight}=document.documentElement;
    return {
      left,top,
      right:Math.min(clientWidth,left+(viewport?.width??clientWidth)),
      bottom:Math.min(clientHeight,top+(viewport?.height??clientHeight)),
    };
  }
  function stop(pet) {
    const active=clips.get(pet);
    if (!active) return;
    active.motion?.cancel();
    active.toy?.remove();
    active.shadowMotion?.cancel();
    active.shadow?.remove();
    delete pet.dataset.mochiGrounded;
    clips.delete(pet);
  }
  function perform(pet,activity) {
    stop(pet);
    if (!activity||pet.closest('[data-mochi-dragging]')) return;
    const {left,right,width,height,top,bottom}=pet.getBoundingClientRect();
    const stage=pet.closest('.mochi-den-stage');
    const room=stage&&!pet.classList.contains('mochi-positioned')?stage.getBoundingClientRect():null;
    const viewport=visibleViewport();
    const ranges={
      left:Math.max(0,Math.min(left-viewport.left-8,room?left-room.left-8:130)),
      right:Math.max(0,Math.min(viewport.right-right-8,room?room.right-right-8:105)),
      up:Math.max(0,Math.min(top-viewport.top-8,room?top-room.top+height*.16:height*.34)),
      down:Math.max(0,Math.min(viewport.bottom-bottom-8,room?room.bottom-bottom-8:height*.14)),
    };
    const toy=activity.toy==='none'?null:document.createElement('span');
    if (toy) {
      toy.className='mochi-play-prop';
      toy.dataset.toy=activity.toy;
      toy.textContent=window.MochiActivities.toys[activity.toy]??'';
      toy.setAttribute('aria-hidden','true');
      (room?stage:pet).append(toy);
    }
    const transform=([offset,x,y,angle=0,scale=1])=>{
      const kx=x*(x<0?ranges.left:ranges.right), ky=y*(y<0?ranges.up:ranges.down);
      return {offset,transform:`translate(${kx}px,${ky}px) rotate(${angle}deg) scale(${scale})`,easing:'cubic-bezier(.35,.12,.55,.98)'};
    };
    const motion=lowMotion.matches||typeof pet.animate!=='function'?null:pet.animate(activity.track.map(transform),{duration:activity.duration});
    let shadow, shadowMotion;
    if (motion&&room) {
      shadow=document.createElement('span');
      shadow.className='mochi-contact-shadow';
      shadow.style.cssText=`left:${left-room.left+width*.16}px;top:${bottom-room.top-height*.17}px;width:${width*.68}px;height:${height*.13}px`;
      shadow.setAttribute('aria-hidden','true');
      stage.prepend(shadow);
      pet.dataset.mochiGrounded='true';
      shadowMotion=shadow.animate(activity.track.map(([offset,x,y])=>({
        offset, transform:`translateX(${x*(x<0?ranges.left:ranges.right)}px) scale(${1+Math.min(0,y)*.35})`,
        opacity:1+Math.min(0,y)*.48,easing:'cubic-bezier(.35,.12,.55,.98)',
      })),{duration:activity.duration});
    }
    const current={motion,toy,shadow,shadowMotion};
    clips.set(pet,current);
    motion?.finished.then(()=>{if(clips.get(pet)===current)stop(pet);},()=>{});
  }
  const durations = {yarn:3900,climb:4200,sneak:2600,purr:3000,sleep:5000,proud:2700,startle:1600};
  const duration = mood => durations[mood] || 2100;
  const line = (move,language) => move[language==='en'?2:language==='ms'?3:1];
  const effect = mood => ({sleep:'z Z',laugh:'✧ ✦',hop:'✧',dance:'♪ ✧',bright:'✦',sad:'💧',purr:'♥',sneak:'· ·',proud:'✦ ♡',startle:'!'})[mood]||'';
  function idle(pet, canPlay, play, health, showcase=false, pace=()=> 'balanced') {
    let next=0, timer=0, visible=true;
    function schedule(first=false) {
      clearTimeout(timer);
      if (!visible || document.hidden) return;
      const multiplier={calm:1.8,balanced:1,playful:.7}[pace()]||1;
      timer=setTimeout(()=>{
        const rect=pet.getBoundingClientRect();
        if (!document.hidden&&rect.bottom>0&&rect.top<innerHeight&&rect.width&&canPlay()) {
          const index=next++;
          if (index<2||!activities.length) play(idleMoves[index%idleMoves.length]);
          else {
            const activity=activities[(index*13+7)%activities.length];
            play(activity.speech,activity);
          }
        }
        schedule();
      }, (health()<35?24000:first?(showcase?2600:6500):showcase?5600+Math.random()*3800:9500+Math.random()*6500)*multiplier);
    }
    schedule(true);
    if ('IntersectionObserver' in window) new IntersectionObserver(([entry])=>{
      if (entry.isIntersecting===visible) return;
      visible=entry.isIntersecting;schedule(next===0);
    }).observe(pet);
    document.addEventListener('visibilitychange',()=>schedule(next===0));
  }
  function renderWhenVisible(pet,ready) {
    if (!window.MochiAvatar) return;
    if (!('IntersectionObserver' in window)) {ready(window.MochiAvatar.mount(pet));return;}
    const observer=new IntersectionObserver(([entry])=>{
      if (!entry.isIntersecting) return;
      observer.disconnect();
      ready(window.MochiAvatar.mount(pet));
    });
    observer.observe(pet);
  }

  let audio, soundOn=false, lastSound=0;
  const voices=new Set();
  function stopSound() {
    for (const voice of voices) {try {voice.stop();} catch {}}
    voices.clear();
  }
  try { soundOn=sessionStorage.getItem('mochi-sound')==='on'; } catch {}
  const soundCapable=()=>!!(window.AudioContext||window.webkitAudioContext);
  const soundEnabled=()=>soundOn&&soundCapable();
  function unlockSound() {
    if (!soundEnabled()) return;
    try {
      if (!audio) audio=new (window.AudioContext||window.webkitAudioContext)();
      if (audio.state==='suspended') audio.resume().catch(()=>{});
    } catch {}
  }
  function soundFor(mood, preview=false) {
    if (!soundEnabled()||audio?.state!=='running'||document.hidden||(!preview&&Date.now()-lastSound<900)) return;
    const effects = {
      laugh:[[0,540,820,.14],[.13,600,890,.13],[.25,730,470,.17]],
      purr:[[0,31,36,.7]], wave:[[0,425,610,.15],[.13,600,335,.29]],
      yarn:[[0,440,575,.13],[.14,545,380,.23]], climb:[[0,490,680,.17]],
      startle:[[0,580,900,.12]], proud:[[0,500,700,.17],[.17,710,430,.24]],
      bright:[[0,420,660,.2]], sneak:[[0,355,430,.15]], hop:[[0,500,665,.12]],
      meow:[[0,470,670,.42],[.55,460,620,.32]],
      'long-meow':[[0,415,630,.6],[.95,480,700,.76],[2.1,420,590,.74],[3.25,525,725,1.08],[4.85,425,575,.66]],
    };
    if (!effects[mood]) return;
    lastSound=Date.now();
    for (const [delay,from,to,length] of effects[mood]) {
      const start=audio.currentTime+delay+.015;
      const voice=audio.createOscillator(), envelope=audio.createGain(), filter=audio.createBiquadFilter();
      const feline=mood==='meow'||mood==='long-meow';
      voice.type=mood==='purr'||feline?'sawtooth':'triangle';
      voice.frequency.setValueAtTime(from,start);
      voice.frequency.exponentialRampToValueAtTime(to,start+length*(feline?.29:.7));
      voice.frequency.exponentialRampToValueAtTime(Math.max(25,to*(feline?.59:.8)),start+length);
      filter.type='lowpass';
      filter.frequency.value=mood==='purr'?135:feline?950:1650;
      envelope.gain.setValueAtTime(.001,start);
      envelope.gain.exponentialRampToValueAtTime(mood==='purr'?.05:feline?.043:.072,start+.04);
      envelope.gain.exponentialRampToValueAtTime(.001,start+length);
      voice.connect(filter).connect(envelope).connect(audio.destination);
      voices.add(voice);
      voice.onended=()=>voices.delete(voice);
      voice.start(start);
      voice.stop(start+length+.02);
    }
  }
  async function toggleSound() {
    soundOn=!soundOn;
    try {sessionStorage.setItem('mochi-sound',soundOn?'on':'off');} catch {}
    if (soundOn) {
      unlockSound();
      try {await audio?.resume();soundFor('wave',true);} catch {}
    } else stopSound();
    return soundEnabled();
  }
  document.addEventListener('pointerdown',unlockSound,{passive:true});
  document.addEventListener('keydown',unlockSound);
  function draggable(pet, anchor=pet, storageKey='', onDragStart) {
    const header=anchor===pet?null:document.querySelector('.workbench-header,.workspace-header');
    const sidebar=anchor===pet?null:document.querySelector('.workspace-sidebar');
    const chat=anchor.querySelector('.mochi-float-chat');
    let start=null, preferred=null, target=null, frame=0, suppressClick=false, restored=false;
    function persist(value) {
      if (!storageKey) return;
      try {
        if (value) sessionStorage.setItem(storageKey, JSON.stringify(value));
        else sessionStorage.removeItem(storageKey);
      } catch { /* Position is optional. */ }
    }
    function moveTo(x,y) {
      const width=anchor.offsetWidth, height=anchor.offsetHeight;
      if (!width||!height) return;
      const viewport=visibleViewport();
      const chatTop=chat?Math.min(0,chat.offsetTop):0;
      const chatRight=chat?Math.max(0,chat.offsetLeft+chat.offsetWidth-width):0;
      const edge=8;
      const right=Math.floor(viewport.right-edge-width-chatRight);
      const sidebarRect=sidebar?.getBoundingClientRect();
      const contentEdge=sidebarRect?.left<=viewport.left+edge&&sidebarRect.height>0 ? sidebarRect.right : viewport.left;
      const left=Math.ceil(Math.min(Math.max(viewport.left,contentEdge)+edge,Math.max(viewport.left+edge,right)));
      const minY=Math.ceil(viewport.top+edge-chatTop);
      const maxY=Math.floor(viewport.bottom-edge-height);
      const headerRect=header?.getBoundingClientRect();
      const headerCoversTop=headerRect?.top<=viewport.top+edge&&headerRect.bottom>viewport.top;
      const top=headerCoversTop&&Math.ceil(headerRect.bottom+edge-chatTop)<=maxY
        ? Math.ceil(headerRect.bottom+edge-chatTop) : minY;
      x=Math.max(left,Math.min(right,Math.round(x)));
      y=Math.max(top,Math.min(maxY,Math.round(y)));
      for (const element of document.querySelectorAll('.feedback-launcher,.mobile-product-nav,.builder-page .nav-bar')) {
        const obstacle=element.getBoundingClientRect();
        const above=Math.floor(obstacle.top-height-edge);
        if (obstacle.width&&above>=top&&x<obstacle.right+edge&&x+width+chatRight>obstacle.left-edge
          &&y+chatTop<obstacle.bottom+edge&&y+height>obstacle.top-edge) {
          y=above;
        }
      }
      if (anchor===pet&&!anchor.classList.contains('mochi-positioned')) {
        anchor.style.setProperty('--mochi-drag-size',width+'px');
      }
      if (chat) {
        const alignLeft=x+width/2<(viewport.left+viewport.right)/2;
        const above=y-(headerCoversTop?headerRect.bottom:viewport.top)-26-edge;
        const below=viewport.bottom-y-height-edge*2;
        const bubbleBelow=above<124&&below>above;
        anchor.dataset.mochiDragLeft=String(alignLeft);
        anchor.dataset.mochiDragTop=String(bubbleBelow);
        anchor.style.setProperty('--mochi-bubble-space',Math.floor((alignLeft?viewport.right-x:x+width-viewport.left)-edge)+'px');
        anchor.style.setProperty('--mochi-bubble-height',Math.max(0,Math.floor(bubbleBelow?below:above))+'px');
      }
      anchor.style.setProperty('--mochi-x',x+'px');
      anchor.style.setProperty('--mochi-y',y+'px');
      anchor.classList.add('mochi-positioned');
      return {x,y};
    }
    function constrain() {
      if (frame||!(target||preferred)) return;
      frame=requestAnimationFrame(()=>{
        frame=0;
        const next=target??preferred;
        if (next) moveTo(next.x,next.y);
      });
    }
    function restore() {
      if (restored||!storageKey||!pet.offsetWidth) return;
      restored=true;
      try {
        const saved=JSON.parse(sessionStorage.getItem(storageKey));
        if (Number.isFinite(saved?.x)&&Number.isFinite(saved.y)) preferred=saved;
      } catch { /* Ignore stale or malformed positions. */ }
      constrain();
    }
    function stopTracking() {
      const pointer=start?.id;
      start=null;
      window.removeEventListener('pointermove',drag);
      window.removeEventListener('pointerup',finish);
      window.removeEventListener('pointercancel',finish);
      delete anchor.dataset.mochiDragging;
      if (pointer!==undefined&&pet.hasPointerCapture(pointer)) pet.releasePointerCapture(pointer);
    }
    function park() {
      cancelAnimationFrame(frame);
      frame=0;
      preferred=target=null;
      stopTracking();
      anchor.classList.remove('mochi-positioned');
      restored=false;
    }
    pet.addEventListener('pointerdown',event=>{
      if (event.button!==0||!event.isPrimary) return;
      suppressClick=false;
      const rect=anchor.getBoundingClientRect();
      start={id:event.pointerId,x:event.clientX,y:event.clientY,left:rect.left,top:rect.top};
      pet.setPointerCapture(event.pointerId);
      window.addEventListener('pointermove',drag,{passive:true});
      window.addEventListener('pointerup',finish);
      window.addEventListener('pointercancel',finish);
    });
    function drag(event) {
      if (!start||start.id!==event.pointerId) return;
      const dx=event.clientX-start.x,dy=event.clientY-start.y;
      if (!suppressClick&&Math.hypot(dx,dy)<8) return;
      if (!suppressClick) {
        stop(pet);
        suppressClick=true;
        anchor.dataset.mochiDragging='';
        onDragStart?.();
      }
      target={x:start.left+dx,y:start.top+dy};
      constrain();
    }
    function finish(event) {
      if (!start||start.id!==event.pointerId) return;
      if (event.type==='pointerup'&&target) drag(event);
      stopTracking();
      if (!target) return;
      cancelAnimationFrame(frame);
      frame=0;
      preferred=moveTo(target.x,target.y)??preferred;
      target=null;
      persist(preferred);
    }
    pet.addEventListener('lostpointercapture',finish);
    pet.addEventListener('click',event=>{
      if (!suppressClick||event.detail===0) return;
      event.stopImmediatePropagation();
      event.preventDefault();
      suppressClick=false;
    },true);
    pet.addEventListener('keydown',event=>{
      if (event.key==='Escape'&&anchor.classList.contains('mochi-positioned')) {
        park();
        persist(null);
        event.preventDefault();
        return;
      }
      const directions={ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]};
      const direction=directions[event.key];
      if (!direction) return;
      event.preventDefault();
      stop(pet);
      const rect=anchor.getBoundingClientRect();
      preferred=moveTo(rect.left+direction[0]*24,rect.top+direction[1]*24)??preferred;
      persist(preferred);
    });
    window.addEventListener('resize',constrain);
    window.addEventListener('scroll',constrain,{passive:true});
    window.visualViewport?.addEventListener('resize',constrain);
    window.visualViewport?.addEventListener('scroll',constrain);
    return {restore,constrain,park};
  }

  return {moves,activities,line,effect,idle,draggable,renderWhenVisible,perform,stop,duration,soundCapable,soundEnabled,soundFor,toggleSound,stopSound};
})();
