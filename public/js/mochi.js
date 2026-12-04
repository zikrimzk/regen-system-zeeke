/* Recent chat stays in this tab. Coaching preferences are saved to the account. */
(() => {
  const editors = '#step-content, #letter-form';
  const defaults = {nickname:'',goal:'',stage:'',tone:'playful',language:'auto',intro:'new',asleep:false,live:false,napUntil:0};
  const screens = {
    dashboard:'K-Progress',builder:'Resume Studio','cover-letters':'Cover Letter Studio',templates:'Templates',
    profile:'Profile',support:'Support',feedback:'Feedback',notifications:'Notifications',store:'K-Store',payments:'Payment history',
    'token-activity':'Coin activity',mochi:'Mochi’s room',jobs:'Saved jobs',applications:'Applications',
    tailor:'Resume tailoring',interview:'Interview practice'
  };
  const sections = {
    personal:'Personal details',summary:'Profile summary',education:'Education',experience:'Work experience',
    projects:'Projects',extracurricular:'Activities',skills:'Skills',achievements:'Achievements',
    certifications:'Certifications',additional:'More sections',references:'References',review:'Resume review'
  };
  const screenLabels = {
    dashboard:'kProgress', 'cover-letters':'letters', mochi:'mochi', templates:'templates',
    store:'billing', payments:'payments', 'token-activity':'tokens', notifications:'notifications',
    support:'support', tailor:'tailor', jobs:'jobs', applications:'applications', interview:'interview',
  };
  const expressions = {curious:'Ready to help',bright:'Celebrating',laugh:'Giggling',sad:'Feeling for you',wave:'Saying hello',hop:'Doing a hop',dance:'Dancing',sleep:'Asleep',
    yarn:'Chasing yarn',climb:'Climbing',sneak:'Sneaking',purr:'Purring',proud:'Proud of you',startle:'Wait a second'};
  const withoutEmDash = text=>text.replace(/[^\S\n]*—[^\S\n]*/g, ', ');
  const guidance = [
    ['#p-fullname', 'Use the name you want an employer to address you by.'],
    ['#p-jobtitle', 'Choose a clear title that matches the work you want to do.'],
    ['#p-email, .ref-email', 'Check the spelling so the right person can be reached.'],
    ['#p-phone, .ref-phone', 'Include the country code if an employer might call from overseas.'],
    ['#p-linkedin, #p-portfolio', 'Use a public link that opens without signing in.'],
    ['#s-summary', 'Try two lines: what you do, then one thing you bring to this role.', 'summary'],
    ['.edu-inst', 'Pick your campus to fill the location, or keep the school name you type.'],
    ['.edu-degree', 'Use the qualification name shown on your transcript or certificate.'],
    ['.edu-cgpa', 'Include a grade if it helps. For CGPA, add the scale.'],
    ['.edu-loc, .exp-loc, #p-city', 'A city or state is usually enough.'],
    ['.edu-start, .edu-end, .exp-start, .exp-end', 'Use the months you know. For ongoing work or study, use the checkbox.'],
    ['.edu-current, .exp-current', 'Tick this if you’re still there. Your resume will show “Present.”'],
    ['.exp-title, .extra-role', 'Use a title that makes your responsibilities easy to understand.'],
    ['.exp-company, .extra-org', 'Use a name the reader would recognize.'],
    ['.exp-bullet-input', 'Start with what you did. Add a result or a detail you can explain.', 'experience'],
    ['.proj-title', 'Give the project a short name that tells the reader what it was.'],
    ['.proj-type', 'Add a type if it gives useful context, like Final Year Project.'],
    ['.proj-bullet-input', 'Say what you built, which part was yours, and how you knew it worked.', 'project'],
    ['.extra-bullet-input', 'Describe your contribution and who it helped.', 'activity'],
    ['#sk-lang-entry', 'Add the language and how comfortably you use it.'],
    ['.skill-entry', 'Add skills you can back up with an example. You can paste a list.', 'skills'],
    ['.custom-skill-label', 'Name this group for the skills inside it, like Research methods.'],
    ['#ach-points', 'Name the achievement and what you did to earn it.', 'achievement'],
    ['#cert-points', 'Include the credential, issuer, and year. One per line works well.', 'certification'],
    ['.additional-items', 'Put each entry on its own line, with enough detail to identify it.', 'additional'],
    ['.additional-kind, .additional-title', 'Choose a heading a reader will recognize quickly.'],
    ['.ref-name, .ref-pos', 'Use a referee who knows your work and has agreed to be contacted.'],
    ['#letter-company', 'Copy the company name as it appears in the posting.'],
    ['#letter-role', 'Use the job title from the listing so the purpose is clear.'],
    ['#letter-recipient', '“Hiring Manager” works if you don’t know the recipient’s name.'],
    ['#letter-job-description, #letter-company-details', 'Keep the parts of the posting that explain what the employer needs.'],
    ['#letter-body', 'Give one example that connects your experience to the role.', 'letter'],
  ];

  // Mochi's own field tips, spoken in the chat language chosen by the user.
  const tipsMalay = {
    'Use the name you want an employer to address you by.':
      'Guna nama yang awak nak majikan panggil.',
    'Choose a clear title that matches the work you want to do.':
      'Pilih tajuk jawatan yang jelas dan sepadan dengan kerja yang awak nak.',
    'Check the spelling so the right person can be reached.':
      'Semak ejaan supaya orang yang betul boleh dihubungi.',
    'Include the country code if an employer might call from overseas.':
      'Letak kod negara kalau majikan mungkin telefon dari luar negara.',
    'Use a public link that opens without signing in.':
      'Guna pautan awam yang boleh dibuka tanpa log masuk.',
    'Try two lines: what you do, then one thing you bring to this role.':
      'Cuba dua baris: apa yang awak buat, kemudian satu kelebihan yang awak bawa untuk jawatan ini.',
    'Pick your campus to fill the location, or keep the school name you type.':
      'Pilih kampus untuk isi lokasi, atau kekalkan nama sekolah yang awak taip.',
    'Use the qualification name shown on your transcript or certificate.':
      'Guna nama kelayakan seperti yang tertulis pada transkrip atau sijil.',
    'Include a grade if it helps. For CGPA, add the scale.':
      'Letak gred kalau ia membantu. Untuk CGPA, sertakan skalanya.',
    'A city or state is usually enough.':
      'Nama bandar atau negeri biasanya sudah cukup.',
    'Use the months you know. For ongoing work or study, use the checkbox.':
      'Isi bulan yang awak ingat. Kalau masih bekerja atau belajar, tandakan kotak itu.',
    'Tick this if you’re still there. Your resume will show “Present.”':
      'Tandakan kalau awak masih di situ. Resume akan tunjuk “Present.”',
    'Use a title that makes your responsibilities easy to understand.':
      'Guna tajuk yang buat tanggungjawab awak mudah difahami.',
    'Use a name the reader would recognize.':
      'Guna nama yang pembaca akan kenal.',
    'Start with what you did. Add a result or a detail you can explain.':
      'Mula dengan apa yang awak buat. Tambah hasil atau butiran yang awak boleh jelaskan.',
    'Give the project a short name that tells the reader what it was.':
      'Beri projek nama pendek yang terus bagi gambaran.',
    'Add a type if it gives useful context, like Final Year Project.':
      'Tambah jenis projek kalau membantu, contohnya Projek Tahun Akhir.',
    'Say what you built, which part was yours, and how you knew it worked.':
      'Ceritakan apa yang dibina, bahagian mana awak buat dan macam mana awak tahu ia berjaya.',
    'Describe your contribution and who it helped.':
      'Terangkan sumbangan awak dan siapa yang mendapat manfaat.',
    'Add the language and how comfortably you use it.':
      'Tambah bahasa dan sejauh mana awak selesa menggunakannya.',
    'Add skills you can back up with an example. You can paste a list.':
      'Tambah kemahiran yang awak boleh buktikan dengan contoh. Boleh tampal senarai.',
    'Name this group for the skills inside it, like Research methods.':
      'Namakan kumpulan ini ikut kemahiran di dalamnya, contohnya Kaedah penyelidikan.',
    'Name the achievement and what you did to earn it.':
      'Nyatakan pencapaian dan apa yang awak buat untuk mendapatkannya.',
    'Include the credential, issuer, and year. One per line works well.':
      'Masukkan nama sijil, pengeluar dan tahun. Satu untuk setiap baris.',
    'Put each entry on its own line, with enough detail to identify it.':
      'Letak setiap satu pada baris sendiri, dengan butiran yang cukup jelas.',
    'Choose a heading a reader will recognize quickly.':
      'Pilih tajuk bahagian yang pembaca cepat faham.',
    'Use a referee who knows your work and has agreed to be contacted.':
      'Pilih perujuk yang kenal kerja awak dan sudah setuju untuk dihubungi.',
    'Copy the company name as it appears in the posting.':
      'Salin nama syarikat tepat seperti dalam iklan jawatan.',
    'Use the job title from the listing so the purpose is clear.':
      'Guna nama jawatan dalam iklan supaya tujuan surat jelas.',
    '“Hiring Manager” works if you don’t know the recipient’s name.':
      'Tak tahu nama penerima? “Hiring Manager” sudah memadai.',
    'Keep the parts of the posting that explain what the employer needs.':
      'Simpan bahagian iklan yang menerangkan apa yang majikan perlukan.',
    'Give one example that connects your experience to the role.':
      'Beri satu contoh yang kaitkan pengalaman awak dengan jawatan ini.',
    'Choose the option that best matches your situation.':
      'Pilih yang paling sesuai dengan keadaan awak.',
    'Tick this only if it applies to you.':
      'Tandakan hanya kalau ia berkaitan dengan awak.',
    'Start with the clearest detail. Add more only if it helps the reader.':
      'Mula dengan butiran paling jelas. Tambah lagi hanya kalau membantu pembaca.',
    'Use the wording you’d want a reader to see.':
      'Tulis ayat yang awak nak pembaca nampak.',
    'Try a verb that tells the reader exactly what you did.':
      'Cuba kata kerja yang terus tunjuk apa yang awak buat.',
    'Could this be two or three sentences? Keep the detail that best fits the role.':
      'Boleh jadikan dua atau tiga ayat? Kekalkan butiran yang paling kena dengan jawatan.',
  };

  function tipFor(field) {
    const match = guidance.find(([selector]) => field.matches(selector));
    if (match) return {text:match[1],kind:match[2]||''};
    if (field.matches('select')) return {text:'Choose the option that best matches your situation.'};
    if (field.type === 'checkbox') return {text:'Tick this only if it applies to you.'};
    if (field.matches('textarea')) return {text:'Start with the clearest detail. Add more only if it helps the reader.'};
    return {text:'Use the wording you’d want a reader to see.'};
  }
  function excerpt(field) {
    const raw=field.value, caret=field.selectionEnd??raw.length;
    const start=Math.max(0,Math.min(raw.length-900,caret-650));
    return raw.slice(start,start+900).replace(/^[\uDC00-\uDFFF]|[\uD800-\uDBFF]$/g,'').trim();
  }
  function localTip(tip, value) {
    if (value.length<24) return tip.text;
    if (['experience','project','activity'].includes(tip.kind) && /(^|\n)\s*(responsible for|helped with|worked on)\b/i.test(value)) {
      return 'Try a verb that tells the reader exactly what you did.';
    }
    if (tip.kind==='summary' && value.length>460) return 'Could this be two or three sentences? Keep the detail that best fits the role.';
    return tip.text;
  }

  function init() {
    const teaser = window.ReGenText?.get('mochi.teaser') || 'Want to play? See the packages that include Mochi.';
    const panel=document.getElementById('mochi-panel');
    const floating=document.querySelector('[data-mochi-float]');
    if (!panel || !floating || typeof Api==='undefined' || !window.MochiPlay) return;
    const heading = document.querySelector('.dashboard-page .dash-page-header, .template-page .workspace-heading');
    heading?.append(floating);
    const visibility=document.querySelector('[data-mochi-visibility]');
    const openers=document.querySelectorAll('[data-mochi-open]');
    const stage=floating.querySelector('[data-mochi-float-stage]');
    const dockedLayout=matchMedia('(max-width: 760px)');
    let dockVisible=true;
    const text=(key,fallback)=>window.ReGenText?.get('mochi.'+key,fallback) ?? fallback;
  const tx=(key,fallback,values={})=>Object.entries(values).reduce((text,[name,value])=>text.replace('{'+name+'}',()=>value),window.ReGenText?.get('mochi.'+key,fallback)||fallback);
    const visibilityKey='kerjayaku-mochi-hidden';
    let mascotHidden=false;
    try { mascotHidden=localStorage.getItem(visibilityKey)==='1'; } catch {}
    const find=(key, root=panel)=>root.querySelector('[data-mochi-'+key+']');
    const bubble=find('bubble',floating), bubbleText=find('bubble-text',floating);
    const pet=find('pet',floating), fx=find('fx',floating);
    const den=document.querySelector('[data-mochi-den]');
    const denState=den&&find('den-state',den), denCaption=den&&find('den-line',den);
    const meet=den&&find('kenal',den);
    if (den) find('den-stage',den).append(pet);
    const playKit=window.MochiPlay;
    const assist=window.MochiAssist;
    const roomClosed=document.querySelector('[data-mochi-room-closed]');
    const roomPlay=den&&find('room-play',den), roomSupport=den&&find('room-support',den);
    const roomSound=den&&find('room-sound',den);
    const reducedMotion=matchMedia('(prefers-reduced-motion: reduce)');
    const activitySelect=den&&find('activity',den);
    if (activitySelect) playKit.activities.forEach((activity,i)=>activitySelect.add(new Option(activity.label,i)));
    const petPosition = playKit.draggable(pet, den ? pet : floating, den ? '' : 'regen-mochi-position', hideBubble);
    const intro=find('intro'), chat=find('chat'), options=find('options'), sleepView=find('sleep-view'), locked=find('locked');
    const history=find('history'), composer=find('compose'), message=composer.elements.message;
    const supportHistory=history.cloneNode(false);
    supportHistory.removeAttribute('data-mochi-history');
    supportHistory.setAttribute('aria-label',text('productHelp','Ask about Kerjayaku'));
    supportHistory.hidden=true;
    history.after(supportHistory);
    const preferenceButton=find('options-button'), liveButton=find('live'), status=find('status');
    const soundButton=find('sound');
    const channel='BroadcastChannel' in window?new BroadcastChannel('regen-mochi-preferences'):null;
    const urlScreen=location.pathname.replace(/^\/|\/$/g,'');
    const screenAliases = {'store/activity':'token-activity','store/payments':'payments','payments/result':'payments','jobs/saved':'jobs'};
    const screen = screenAliases[urlScreen] || (Object.hasOwn(screens, urlScreen) ? urlScreen : 'dashboard');
    let section=new URLSearchParams(location.search).get('section')||'';
    let profile={...defaults}, access=null, available=null, chatAllowed=false, health=100;
    let autoplay=true, allowSound=true, editorReactions=true, adminPlayOnly=false, pace='balanced', naps=true;
    let scheduled=false;
    let liveAvailable=false, liveFeedback=true, feedbackSeconds=90, avatar=null, rendererPending=false, loadFailed=false, refreshing=false, revision=0;
    let view='chat', opener=null, mood='curious', moodTimer=0, bubbleTimer=0;
    let field=null, fieldTip=null, displayedTip='', fieldTimer=0, fieldRequest=null, fieldRevision=0, lastExcerpt='', nextFieldRequest=0;
    let displayedModel=false;
    let coaching=null, conversation=[], pendingAgentTurns=[], agentKind=null, retryTurn=null, useSavedResume=false, chatRequest=null, writing=false, saving=false, localJoke=0;
    const memoryKey='kerjayaku-mochi-chat';
    const memoryLifetime=23*60*60*1000;
    const recentTurns=24;
    let chatScope=null, transcript=[], rememberedLetter=null, lastPassage=null, restoreOnStatus=false, memoryTimer=0;
    let memoryAvailable=false, savedConversation=null, recoveredRequest=null, supportDraft=null, taskSeal=null;
    let startedAt=0, reopenAt='', latestProposal=null, daily=null, dailyTimer=0, clearFrom='chat', publicLookup=false;
    let thinking=null;
    const followingLog=new WeakSet();
    for (const log of [history,supportHistory]) {
      for (const event of ['wheel','touchstart','pointerdown','keydown']) {
        log.addEventListener(event,()=>followingLog.delete(log),{passive:true});
      }
      // Keep the composer focused through the press so a mobile layout change cannot move the target.
      log.addEventListener('mousedown',event=>{
        if (event.button===0 && document.activeElement===message
            && event.target.closest('a[href],button,summary,input[type="checkbox"]')) event.preventDefault();
      });
    }
    const troubleshooting = new Map();
    let playIndex=0, denLine='', lastPlayAt=0, playingUntil=0;
    let napTimer=0, wasNapping=false, longActs=0, lastNapAttempt=0;
    let lastReaction=0, reactionCount=0;
    const praised=new Set();
    const contextual = {
      dashboard:['overview',2], builder:['resume',2], 'cover-letters':['letters',2],
      store:['store',2], 'token-activity':['activity',1], payments:['payments',1],
      templates:['templates',1], profile:['profile',1], notifications:['notifications',1], support:['support',1],
    };
    let pageReactions = 0;

    function pageMove(index) {
      const [key,count] = contextual[screen] ?? [];
      if (!key || index >= count) return null;
      const line = window.ReGenText?.get('mochi.' + key + '.' + index, '');
      return line ? [index ? 'purr' : 'wave',line,line,line] : null;
    }

    const inResumeReview=()=>screen==='builder' && Boolean(document.querySelector('.builder-left.is-final'));
    const locationName=()=>{
      if (inResumeReview()) return window.ReGenText.get('review.resume',sections.review);
      if (screen==='builder'&&Object.hasOwn(sections,section)) return window.ReGenText.get('section.'+section,sections[section]);
      if (screen==='profile') return text('locationProfile');
      if (screen==='builder') return tx("screenBuilder","Resume Studio");
      if (screen==='feedback') return tx("screenFeedback","Feedback");
      return screenLabels[screen] ? window.ReGenText.get('nav.'+screenLabels[screen],screens[screen]) : screens[screen];
    };
    const setText=(node,value)=>{if(node.textContent!==value) node.textContent=value;};
    const open=()=>panel.open;
    const isNapping=()=>Number(profile.napUntil)*1000>Date.now();
    const isSleeping=()=>profile.asleep||isNapping();
    const hasProposals=()=>Boolean(history.querySelector('.mochi-proposal'));
    const visibleState=()=>isSleeping()?'sleep':mood;
    const phrase=(english,malay)=>(profile.language==='ms' || (profile.language==='auto' && document.documentElement.lang.startsWith('ms'))) ? malay : english;
    const say=line=>phrase(line,tipsMalay[line]??line);
    const chatLanguage=text=>profile.language==='auto' && !assist?.useMalay.test(text) ? 'en' : profile.language;

    function updateShare() {
      const canShare=field?.isConnected&&fieldTip?.kind&&liveAvailable&&!field.readOnly&&!field.disabled;
      const button=find('share');
      button.hidden=!canShare;
      if (canShare) {
        setText(button,text(fieldTip.kind==='letter'?'chatShareLetter':field.value.trim()?'chatShare':'chatDraftField'));
        button.title=text(fieldTip.kind==='letter'?'chatShareLetterHint':'chatShareFieldHint');
      }
    }

    function updateOpeners() {
      const offscreenDock=heading&&dockedLayout.matches&&!dockVisible&&!floating.classList.contains('mochi-positioned');
      const roomHasChat=Boolean(den && access && available);
      openers.forEach(button=>{
        button.setAttribute('aria-expanded',String(open()));
        button.hidden=available===false || (button.matches('.mochi-header-chat:not(.studio-mochi-chat)')
          && (roomHasChat || (!den && !stage.hidden && !offscreenDock)));
      });
    }

    function update() {
      const entitled=access===true;
      const pose=visibleState();
      const visible=available===true;
      const sleeping=isSleeping(), supporting=view==='support';
      stage.hidden = !visible || !!den || mascotHidden;
      floating.hidden = stage.hidden;
      if (visibility) {
        visibility.hidden = !visible;
        const visibilityLabel=mascotHidden?text('show','Show floating Mochi'):text('hide','Hide floating Mochi');
        visibility.setAttribute('aria-label',visibilityLabel);
        visibility.setAttribute('aria-expanded',String(!mascotHidden));
        visibility.title=visibilityLabel;
      }
      if (!entitled) hideBubble();
      (den||floating).dataset.mochiMood=pose;
      panel.dataset.mochiMood=pose;
      floating.dataset.mochiOpen=String(open());
      pet.setAttribute('aria-label',isNapping()?tx("napping","Mochi is napping"):profile.asleep?tx("wake","Wake Mochi"):entitled?tx("petLabel","Pet Mochi"):tx("meetLabel","Meet Mochi"));
      pet.title=isNapping()?tx("napping","Mochi is napping"):tx("tapDrag","Tap or drag Mochi");
      setText(fx,playKit.effect(pose));
      if (den) {
        den.hidden=!visible;
        setText(denState,!entitled?text('roomGuest'):pose==='sleep'?text('roomNapping'):mood==='curious'?text('roomReady'):text('expression.'+mood,expressions[mood]));
        setText(denCaption,isNapping()?phrase('Shh… Mochi tengah lena. Nanti dia bangun sendiri.','Shh… Mochi tengah lena. Nanti dia bangun sendiri.'):denLine||(!entitled?teaser:profile.asleep?phrase('Shh… tap to wake me.','Senyap… sentuh untuk kejutkan saya.'):
          playKit.line(['','Tap je. Berani tak?','Tap me. I dare you.','Sentuh je. Berani tak?'],profile.language)));
        find('den-chat',den).hidden=!entitled;
        if (roomSupport) roomSupport.hidden=!visible;
        if (roomPlay) {
          roomPlay.hidden=!entitled;
          roomPlay.querySelectorAll('button,select').forEach(item=>item.disabled=sleeping||saving);
        }
        find('adopt',den).hidden=entitled;
        meet.hidden=!entitled||sleeping||profile.intro!=='new';
      }
      if (roomClosed) {
        roomClosed.hidden=visible;
        setText(roomClosed,available===false?tx("roomClosed","Mochi’s room is closed right now."):loadFailed?tx("roomCheckFailed","Couldn’t check if Mochi is home. Refresh to try again."):tx("roomChecking","Checking if Mochi is home…"));
      }
      document.querySelectorAll('[data-mochi-room-link]').forEach(link=>link.hidden=available===false);
      setText(find('expression'),entitled&&pose!=='curious'?text('expression.'+pose,expressions[pose]):text('coach','Career coach'));
      locked.hidden=entitled||supporting;
      find('packages').hidden=access!==false;
      setText(find('access-message'),access===false?text('packageRequired','Mochi comes with selected Kerjayaku packages.'):loadFailed?tx("accessFailed","I couldn’t check your access. Open Mochi again to retry."):tx("accessChecking","Checking your Mochi access…"));
      sleepView.hidden=!entitled||!sleeping||supporting;
      find('wake').hidden=isNapping();
      setText(find('sleep-copy'),isNapping()?phrase('Mochi dah penat sangat. He’ll wake up on his own in a little while.','Mochi dah penat sangat. Sekejap lagi dia bangun sendiri.')
        : phrase('Mochi is asleep. He’ll stay quiet until you wake him.','Mochi tengah tidur. Dia diam sampai awak kejutkan.'));
      preferenceButton.hidden=!entitled||sleeping;
      find('sleep').hidden=!entitled||sleeping;
      preferenceButton.setAttribute('aria-expanded',String(entitled&&view==='options'));
      intro.hidden=!entitled||sleeping||view!=='intro';
      options.hidden=!entitled||sleeping||view!=='options';
      find('lookup-hint').hidden=!publicLookup;
      find('clear-view').hidden=!entitled||view!=='clear';
      find('clear').hidden=!entitled||view==='clear'||(!transcript.length&&!latestProposal&&!useSavedResume);
      const reviewOnly=!supporting && !chatAllowed && hasProposals();
      chat.hidden = !supporting && (!entitled || sleeping || (!chatAllowed && !reviewOnly) || view !== 'chat');
      find('play-only').hidden=!entitled||chatAllowed||reviewOnly||sleeping||view!=='chat';
      history.hidden=supporting;
      supportHistory.hidden=!supporting;
      find('support',chat).hidden=supporting;
      find('back-chat').hidden=!supporting||(!chatAllowed&&!hasProposals());
      message.placeholder=supporting ? phrase('Ask Mochi about this page…','Tanya Mochi tentang halaman ini…')
        : (agentKind==='question'||coaching?.kind==='question') ? phrase('Reply with what you know…','Balas dengan maklumat yang awak tahu…')
        : text('chatPlaceholder');
      const savedGoal=find('saved-goal');
      savedGoal.hidden=!profile.goal;
      setText(savedGoal,profile.goal?tx("workingToward","What we’re working toward: ")+profile.goal:'');
      find('forget').hidden=profile.intro!=='known';
      liveButton.hidden=!liveAvailable||!liveFeedback;
      liveButton.setAttribute('aria-pressed',String(profile.live));
      const memoryButton=find('memory');
      memoryButton.hidden=!memoryAvailable||(!chatAllowed&&!savedConversation);
      memoryButton.disabled=writing||saving;
      memoryButton.setAttribute('aria-pressed',String(!!savedConversation));
      setText(memoryButton,text(savedConversation?'stopRememberChat':'rememberChat'));
      soundButton.hidden=!allowSound||!playKit.soundCapable();
      soundButton.setAttribute('aria-pressed',String(allowSound&&playKit.soundEnabled()));
      setText(soundButton,allowSound&&playKit.soundEnabled()?tx("soundsOn","Mochi sounds on"):tx("soundsOff","Mochi sounds off"));
      if (roomSound) {
        roomSound.hidden=soundButton.hidden;
        roomSound.setAttribute('aria-pressed',String(allowSound&&playKit.soundEnabled()));
        roomSound.title=text(allowSound&&playKit.soundEnabled()?'roomSoundOn':'roomSoundOff');
      }
      const modelNote=find('model');
      const count=daily ? text('dailyLeft').replace('{remaining}',daily.remaining).replace('{limit}',daily.limit) : '';
      const offline=phrase('Page help is available while live coaching is offline.','Bantuan halaman tersedia ketika bimbingan langsung di luar talian.');
      const allowance=reviewOnly ? text('agentAllowanceUsed') : daily?.paused ? text('dailyPaused')
        : liveAvailable || daily?.remaining===0 ? count : [count,offline].filter(Boolean).join(' ');
      modelNote.hidden=supporting||!allowance;
      setText(modelNote,allowance);
      setText(find('location'),locationName());
      const current=screen==='builder' ? (inResumeReview()?'review':section) : screen==='cover-letters' ? 'letter' : '';
      for (const link of history.querySelectorAll('[data-mochi-destination]')) {
        const newLetter=new URL(link.href,location.origin).searchParams.get('new')==='1';
        link.hidden=current===link.dataset.mochiDestination&&!newLetter;
      }
      const note=find('field-note');
      note.hidden=supporting||!displayedTip||!!fieldTip?.kind&&!displayedModel;
      setText(note,displayedTip);
      updateShare();
      if (supporting) find('share').hidden=true;
      find('retry').hidden=supporting||!retryTurn||writing;
      find('retry').disabled=writing;
      const resumeButton=find('resume');
      resumeButton.hidden=supporting||(!liveAvailable&&!useSavedResume);
      resumeButton.disabled=writing||saving;
      find('confirm-clear').disabled=saving;
      resumeButton.setAttribute('aria-pressed',String(useSavedResume));
      find('share').disabled=writing;
      composer.hidden=reviewOnly;
      composer.querySelector('button').disabled=writing||reviewOnly;
      panel.dataset.saving=String(saving);
      updateOpeners();
      if (den && visible && !reducedMotion.matches && !rendererPending && window.MochiAvatar) {
        rendererPending=true;
        playKit.renderWhenVisible(pet,renderer=>{avatar=renderer;avatar.setMood(visibleState());});
      }
      if (visible && !document.querySelector('.builder-left.is-final')) petPosition.restore();
    }
    function tell(text='') { setText(status,text); status.hidden=!text; }
    function emotion(next, duration=playKit.duration(next), clip=null, cue=next) {
      clearTimeout(moodTimer);
      playKit.stop(pet);
      playKit.stopSound();
      playingUntil=clip?Date.now()+duration:0;
      mood=Object.hasOwn(expressions,next)?next:'curious';
      update();
      avatar?.setMood(visibleState(),clip?duration:undefined,clip);
      if (access&&allowSound&&!isSleeping()) playKit.soundFor(cue);
      if (!isSleeping() && (mood!=='curious'||clip) && duration) moodTimer=setTimeout(()=>{
        playKit.stop(pet);
        mood='curious'; update(); avatar?.setMood(visibleState());
      },duration);
    }
    function hideBubble() {
      clearTimeout(bubbleTimer);
      bubble.hidden=true;
    }
    function speak(text, kind='tip') {
      if (den||mascotHidden||floating.hasAttribute('data-mochi-dragging')||(!access&&kind!=='teaser')||isSleeping()||open()||!text
        ||document.body.matches('.studio-focus-mode,.letter-proof-mode,.preview-open,[data-studio-mode="preview"],:has(dialog[open],.builder-left.is-final)')) return;
      if (document.querySelector('.letter-working-preview:not([hidden])') && innerWidth >= 1200) return;
      clearTimeout(bubbleTimer);
      setText(bubbleText,text);
      find('bubble-adopt',floating).hidden=kind!=='teaser';
      bubble.hidden=false;
      bubbleTimer=setTimeout(hideBubble,kind==='play'?8500:6500);
    }
    function cancelField() {
      clearTimeout(fieldTimer);
      fieldRequest?.abort();
      fieldRequest=null;
      fieldRevision++;
    }
    function cancelChat() {
      chatRequest?.abort();
      chatRequest=null;
      hideThinking();
      writing=false;
    }
    function storeConversation() {
      if (!chatScope || (!startedAt&&!transcript.length&&!useSavedResume&&!message.value)) return;
      startedAt ||= Date.now();
      const remaining=memoryLifetime-(Date.now()-startedAt);
      if (remaining<=0) {clearConversation();return;}
      const pending=retryTurn?.mode==='agent' ? retryTurn : null;
      try {
        sessionStorage.setItem(memoryKey,JSON.stringify({
          scope:chatScope, startedAt, transcript, conversation, pendingAgentTurns, pending, agentKind,
           reopenAt, latestProposal, supportDraft, taskSeal,
          useSavedResume, rememberedLetter, lastPassage, composerText:view==='chat'?message.value:'',
        }));
      } catch {}
      scheduleMemoryExpiry(remaining);
    }
    function scheduleMemoryExpiry(remaining) {
      clearTimeout(memoryTimer);
      memoryTimer=setTimeout(()=>{
        clearConversation();
        if (open()&&view==='chat') seedChat();
        update();
      },remaining);
    }
    function restoreConversation(scope) {
      let remembered;
      try { remembered=JSON.parse(sessionStorage.getItem(memoryKey)); } catch {}
      clearConversation(false);
      chatScope=scope;
      const began=remembered?.startedAt ?? remembered?.timestamp;
      const remaining=memoryLifetime-(Date.now()-began);
      if (!scope || remembered?.scope!==scope || !(remaining>0)
          || ![remembered.transcript,remembered.conversation,remembered.pendingAgentTurns].every(Array.isArray)) {
        try { sessionStorage.removeItem(memoryKey); } catch {}
        return;
      }
      ({transcript,conversation,pendingAgentTurns,agentKind,useSavedResume,rememberedLetter,lastPassage}=remembered);
      startedAt=began;
      reopenAt=remembered.reopenAt||'';
      if (remembered.latestProposal?.expiresAt * 1000 > Date.now()) latestProposal=remembered.latestProposal;
      supportDraft=remembered.supportDraft??null;
      taskSeal=remembered.taskSeal??null;
      retryTurn=remembered.pending;
      message.value=remembered.composerText||'';fitComposer();
      for (const turn of transcript) append(turn.role,turn.text,null,null,turn.action,false,false,turn.sources);
      if (latestProposal) renderAgentProposal(latestProposal,null);
      if (supportDraft) renderSupportDraft(supportDraft);
      scheduleMemoryExpiry(remaining);
    }
    function clearConversation(erase=true) {
      clearTimeout(memoryTimer);
      startedAt=0;
      reopenAt='';
      latestProposal=null;
      supportDraft=null;
      taskSeal=null;
      pendingAgentTurns=[];
      troubleshooting.clear();
      cancelChat();
      coaching=null;
      agentKind=null;
      conversation=[];
      transcript=[];
      retryTurn=null;
      useSavedResume=false;
      rememberedLetter=null;
      lastPassage=null;
      history.replaceChildren();
      supportHistory.replaceChildren();
      message.value='';fitComposer();
      if (erase) { try { sessionStorage.removeItem(memoryKey); } catch {} }
    }
    function applyState(result) {
      const previous=profile.asleep||wasNapping;
      const checkingAccess=access===null;
      access=result.access===true;
      if (Object.hasOwn(result,'daily')) setDaily(result.daily);
      publicLookup=result.publicLookup??publicLookup;
      if (Object.hasOwn(result,'chatScope') && (chatScope!==result.chatScope||restoreOnStatus)) {
        restoreOnStatus=false;
        restoreConversation(result.chatScope);
      }
      if (Object.hasOwn(result,'memoryAvailable')) memoryAvailable=result.memoryAvailable===true;
      if (Object.hasOwn(result,'conversation')) {
        const saved=result.conversation;
        const previous=savedConversation;
        savedConversation=saved;
        if (saved && !writing && (!previous || previous.id!==saved.id || previous.revision<saved.revision)) restoreSavedChat(saved);
      }
      available=result.available!==false;
      chatAllowed=access&&(result.chatAllowed??result.liveAvailable??chatAllowed);
      if (!chatAllowed&&writing) cancelChat();
      health=result.health??health;
      autoplay=result.autoplay??autoplay;
      scheduled=result.scheduled??scheduled;
      pace=result.pace??pace;
      naps=result.naps??naps;
      liveFeedback=result.liveFeedback??liveFeedback;
      feedbackSeconds=result.feedbackSeconds??feedbackSeconds;
      if (!liveFeedback) cancelField();
      allowSound=result.sound??allowSound;
      if (!allowSound) playKit.stopSound();
      editorReactions=result.editorReactions??editorReactions;
      adminPlayOnly=result.playOnly??adminPlayOnly;
      liveAvailable=chatAllowed&&result.liveAvailable===true;
      profile=access?{...defaults,...result.profile}:{...defaults};
      wasNapping=isNapping();
      clearTimeout(napTimer);
      if (wasNapping) napTimer=setTimeout(()=>{
        wasNapping=false;
        denLine=phrase('Haa… Mochi dah bangun. Mana benang tadi?','Haa… Mochi dah bangun. Mana benang tadi?');
        emotion('wave');
        if (open()&&view==='chat') seedChat();
        if (open()&&view==='support') seedSupport();
        refresh();
      },Math.max(0,profile.napUntil*1000-Date.now()+100));
      if ((!available || (checkingAccess && !chatAllowed)) && open() && view !== 'support') show('support');
      const playNote=find('play-only').querySelector('p');
      setText(playNote,adminPlayOnly?phrase('Jom main! Chat is paused for this account.','Jom main! Sembang untuk akaun ini sedang ditangguhkan.')
        : phrase('Jom main! For resume and cover letter help, pick a package with Mochi chat.','Jom main! Kalau nak bantuan resume dan surat iringan, pilih pakej yang ada sembang Mochi.'));
      find('play-only').querySelector('a').hidden=adminPlayOnly;
      if (!access||previous!==isSleeping()) {
        clearTimeout(moodTimer);
        playKit.stop(pet);
        playKit.stopSound();
        mood='curious';
        denLine='';
      }
      if (!access || profile.asleep) {
        cancelField();
        if (!access) {
          clearConversation();
          chatScope=null;
        } else cancelChat();
        hideBubble();
        displayedTip = '';
      }
      if (isNapping()) {cancelField();cancelChat();hideBubble();tell('');}
      if (reopenAt) {
        const destination=new URL(reopenAt,location.origin);
        const active=new URL(location.href);
        reopenAt='';
        storeConversation();
        if (destination.origin===active.origin && destination.pathname===active.pathname
            && destination.searchParams.get('id')===active.searchParams.get('id') && !isSleeping() && (chatAllowed||hasProposals())) {
          show('chat');
          requestAnimationFrame(()=>{
            if (!open() || view!=='chat') return;
            const latest=history.lastElementChild;
            history.scrollTop=latest?.matches('.mochi-proposal')
              ? history.scrollTop+latest.getBoundingClientRect().top-history.getBoundingClientRect().top-12
              : history.scrollHeight;
          });
        }
      }
      if (access&&!isSleeping()&&open()&&view==='chat') seedChat();
      if (open() && view === 'support') seedSupport();
      update();
      if (previous!==isSleeping()) avatar?.setMood(visibleState());
    }
    function restoreSavedChat(saved) {
      conversation=saved.turns;
      if (!saved.turns.length && !saved.pending) return;
      transcript=saved.turns;
      pendingAgentTurns=[];
      agentKind=saved.lastReply?.kind??null;
      recoveredRequest=saved.pending;
      latestProposal=saved.lastReply?.proposal?.expiresAt*1000>Date.now()?saved.lastReply.proposal:null;
      supportDraft=saved.lastReply?.supportDraft??null;
      history.replaceChildren();
      for (const turn of saved.turns) append(turn.role,turn.text);
      if (saved.lastReply?.navigation) {
        const action=workspaceAction(saved.lastReply.navigation);
        if (action) append('assistant',action.label,null,null,action);
      }
      if (latestProposal) renderAgentProposal(latestProposal,null);
      if (supportDraft) renderSupportDraft(supportDraft);
      if (saved.pending && !message.value) {message.value=saved.pending.message;fitComposer();}
      storeConversation();
    }
    async function setMemory(enabled) {
      if (saving) return false;
      saving=true;
      update();
      try {
        const result=await Api.setMochiConversation(enabled);
        if (!result.success) {tell(text('memoryFailed'));return false;}
        savedConversation=result.conversation;
        recoveredRequest=null;
        if (result.chatScope) chatScope=result.chatScope;
        channel?.postMessage('changed');
        return true;
      } finally {saving=false;update();}
    }
    function renderSupportDraft(draft) {
      const url=new URL(draft.href,location.origin);
      if (url.origin!==location.origin||url.pathname!=='/support') return;
      const card=document.createElement('section');
      card.className='mochi-proposal';
      const title=document.createElement('h3');
      title.textContent=text('supportDraft');
      const subject=document.createElement('p');
      subject.textContent=draft.subject;
      const body=document.createElement('p');
      body.className='mochi-proposal-body';
      body.textContent=draft.body;
      const use=document.createElement('button');
      use.type='button';
      use.className='btn btn-secondary';
      use.textContent=text(screen==='support'?'useSupportDraft':'openSupportDraft');
      use.addEventListener('click',async ()=>{
        if (screen!=='support') {
          if (!canLeaveWorkspacePage()) {tell(text('saveBeforeNavigate'));return;}
          reopenAt=url.pathname+url.search;
          storeConversation();
          location.assign(reopenAt);
          return;
        }
        if (!await window.ReGenMochiSupport?.prepare(draft)) {tell(text('saveBeforeNavigate'));return;}
        use.disabled=true;
        close();
        document.querySelector('#support-create [name="subject"]')?.focus();
        tell(text('supportDraftInForm'));
      });
      card.append(title,subject,body,use);
      appendToLog(history,card,{alignStart:true});
    }
    async function refresh() {
      if (refreshing) return;
      refreshing=true;
      loadFailed=false;
      const mark=revision;
      update();
      try {
        const result=await Api.getMochiStatus();
        if (result.success && (mark===revision || result.access===false)) applyState(result);
        else if (!result.success) loadFailed=true;
      } finally { refreshing=false; update(); }
    }
    function setDaily(allowance) {
      daily=allowance;
      clearTimeout(dailyTimer);
      const reset=Date.parse(daily?.resetsAt)-Date.now()+500;
      if (reset>0 && reset<86401000) dailyTimer=setTimeout(refresh,reset);
    }

    async function save(change) {
      if (saving||!access) return false;
      saving=true;
      tell('');
      update();
      try {
        const result=await Api.saveMochiPreferences(change);
        if (!result.success) {
          if (result.reason==='package') applyState({access:false});
          else if (den&&!open()) denLine=tx("saveFailed","Mochi couldn’t save that yet. Try again.");
          else tell(tx("saveFailed","Mochi couldn’t save that yet. Try again."));
          return false;
        }
        revision++;
        applyState({access:true,available,chatAllowed,health,liveAvailable,profile:result.profile});
        channel?.postMessage('changed');
        return true;
      } finally {saving=false;update();}
    }
    function seedChat() {
      if (history.children.length) return;
      const greeting=phrase(
        (profile.nickname?'Hi, '+profile.nickname+'!':'Hi, I’m Mochi!')+' Want help here, or shall we chat for a bit?',
        (profile.nickname?'Hai, '+profile.nickname+'!':'Hai, saya Mochi!')+' Nak sembang atau perlukan bantuan di sini?'
      );
      append('assistant',liveAvailable ? text('agentIntro') : greeting);
    }
    function seedSupport() {
      if (!supportHistory.children.length) append('assistant',phrase(
        'Hi, I’m Mochi! We’re in '+locationName()+'. Tell me what you’re working on and we’ll take it from there.',
        'Hai, saya Mochi! Kita di '+locationName()+'. Cerita apa yang awak sedang buat, kita bincang sama-sama.'
      ),null,null,null,true);
    }
    function show(next, trigger) {
      if (!open()) {
        opener=trigger||null;
        panel.hidden=false;
        if (dockedLayout.matches) panel.showModal();
        else panel.show();
      }
      hideBubble();
      cancelField();
      tell('');
      if ((next==='support')!==(view==='support')) {message.value='';fitComposer();}
      view=next;
      if (next==='intro') {
        for (const key of ['nickname','goal','stage','tone','language']) intro.elements[key].value=profile[key];
      }
      if (next==='chat'&&access&&!isSleeping()) seedChat();
      if (next==='support') seedSupport();
      update();
      position();
      (next==='intro'?intro.querySelector('input'):next==='clear'?find('cancel-clear'):panel.querySelector('h2')).focus({preventScroll:true});
      if (access===null) refresh();
    }
    function close() {
      panel.close();
      panel.hidden=true;
      update();
      const restore = () => {
        const target = opener?.isConnected && opener.getClientRects().length ? opener
          : [...openers].find(button=>button.getClientRects().length && !button.disabled);
        target?.focus({preventScroll:true});
      };
      restore();
      requestAnimationFrame(()=>{
        if (!open() && (document.activeElement===document.body || panel.contains(document.activeElement))) restore();
      });
    }
    dockedLayout.addEventListener('change',()=>{
      if (!open()) return;
      const focused=panel.contains(document.activeElement) ? document.activeElement : panel.querySelector('h2');
      panel.close();
      if (dockedLayout.matches) panel.showModal();
      else panel.show();
      focused.focus({preventScroll:true});
    });
    function appendToLog(log,row,{force=false,alignStart=false}={}) {
      const follow=force||followingLog.has(log)||log.scrollHeight-log.scrollTop-log.clientHeight<56;
      log.append(row);
      if (log.children.length>recentTurns+6) log.firstElementChild.remove();
      if (!follow) return;
      const top=alignStart||row.offsetHeight>log.clientHeight
        ? log.scrollTop+row.getBoundingClientRect().top-log.getBoundingClientRect().top-12 : log.scrollHeight;
      const smooth=!reducedMotion.matches&&!document.documentElement.hasAttribute('data-reduce-effects');
      if (smooth) followingLog.add(log);
      log.scrollTo({top,behavior:smooth?'smooth':'instant'});
    }
    function showThinking(key) {
      const row=document.createElement('p');
      row.className='mochi-turn mochi-thinking';
      const dots=document.createElement('span');
      dots.className='mochi-thinking-dots';
      dots.setAttribute('aria-hidden','true');
      for (let index=0;index<3;index++) dots.append(document.createElement('span'));
      row.append(dots,document.createTextNode(text(key)));
      thinking=row;
      appendToLog(history,row);
    }
    function hideThinking() {
      thinking?.remove();
      thinking=null;
    }
    function append(role,text,suggestion,target,action=null,supporting=false,remember=false,sources=[]) {
      if (!text) return;
      if (remember && !supporting) {
        transcript=[...transcript,{role,text,action,sources}].slice(-recentTurns);
        storeConversation();
      }
      const row=document.createElement('p');
      row.className='mochi-turn mochi-turn-'+role;
      const speaker=document.createElement('span');
      speaker.className='sr-only';
      speaker.textContent=role==='user'?tx("you","You: "):'Mochi: ';
      row.append(speaker,document.createTextNode(role==='assistant'?withoutEmDash(text):text));
      if (role==='assistant'&&typeof suggestion==='string'&&suggestion) {
        suggestion=withoutEmDash(suggestion);
        const draft=document.createElement('span');
        draft.className='mochi-suggestion';
        draft.textContent=suggestion;
        const use=document.createElement('button');
        use.type='button';
        use.className='mochi-use-suggestion';
        use.textContent=target?tx("useSuggestion","Use suggestion"):tx("copyDraft","Copy draft");
        use.addEventListener('click',async ()=>{
          if (!target) {
            try {
              await navigator.clipboard.writeText(suggestion);
              tell(tx("draftCopied","Draft copied."));
            } catch {
              const range=document.createRange();
              range.selectNodeContents(draft);
              window.getSelection()?.removeAllRanges();
              window.getSelection()?.addRange(range);
              tell(tx("draftSelected","Draft selected. Copy it to use it."));
            }
            return;
          }
          const {element,original,start,end}=target;
          const replacement=original.slice(0,start)+suggestion+original.slice(end);
          if (!element.isConnected||element.value!==original||element.disabled||element.readOnly) {
            tell(tx("fieldChanged","This field changed. Share the current text to get an updated suggestion."));
            return;
          }
          if (element.maxLength>=0&&replacement.length>element.maxLength) {
            tell(tx("draftOverField","This draft is longer than the field allows. Ask Mochi to shorten it."));
            return;
          }
          element.value=replacement;
          element.dispatchEvent(new Event('input',{bubbles:true}));
          element.dispatchEvent(new Event('change',{bubbles:true}));
          use.disabled=true;
          use.textContent=tx("applied","Applied");
          tell(tx("suggestionAdded","Suggestion added to your field."));
        });
        row.append(draft,use);
      }
      if (action) {
        const link=document.createElement('a');
        link.className='mochi-ticket-action';
        link.textContent=action.label;
        link.href=action.href;
        if (action.section) {
          link.dataset.mochiDestination=action.section;
          link.addEventListener('click',event=>{
            if (event.metaKey||event.ctrlKey||event.shiftKey||event.altKey) return;
            if (!canLeaveWorkspacePage()) {
              event.preventDefault();
              tell(text('saveBeforeNavigate'));
              return;
            }
            reopenAt=action.href;
            storeConversation();
          });
        }
        row.append(link);
      }
      for (const source of sources) {
        if (!source?.href?.startsWith('https://')) continue;
        const link=document.createElement('a');
        link.className='mochi-ticket-action';
        link.href=source.href;
        link.textContent=source.label;
        link.target='_blank';
        link.rel='noopener noreferrer';
        row.append(link);
      }
      const log=supporting?supportHistory:history;
      appendToLog(log,row,{force:role==='user'});
      return row;
    }

    function renderAgentProposal(proposal, letterContext) {
      const row=document.createElement('form');
      row.className='mochi-proposal';
      const title=document.createElement('h3');
      title.textContent=text('agentReview');
      const destination=document.createElement('p');
      destination.className='mochi-proposal-destination';
      const sectionName=proposal.section==='letter' ? text('agentLetter')
        : ReGenText.get('section.'+proposal.section,sections[proposal.section]);
      destination.textContent=[proposal.documentTitle,sectionName,proposal.entryLabel].filter(Boolean).join(' · ');
      const mode=document.createElement('p');
      mode.className='mochi-proposal-mode';
      const activeLetter=letterContext??(screen==='cover-letters'?window.ReGenMochiLetter?.context():null);
      const newLetterPage=screen==='cover-letters'&&new URLSearchParams(location.search).get('new')==='1';
      const localLetter=proposal.section==='letter' && !proposal.documentId
        && (activeLetter?.id===0 || (proposal.mode==='newLetter'&&newLetterPage));
      const previousValue=localLetter ? activeLetter?.body : proposal.previous;
      mode.textContent=text(proposal.reason==='duplicate' ? 'agentNoChange' : proposal.mode==='updateEducationDates' ? 'agentUpdateStudyDates'
        : previousValue || proposal.mode==='replace' ? 'agentReplace' : proposal.mode==='add' ? 'agentAdd' : 'agentFill');
      row.append(title,destination,mode);
      if (proposal.alreadyPresent?.length) {
        const known=document.createElement('p');
        known.className='mochi-proposal-known';
        known.lang='en';
        known.textContent=text('agentAlreadyHave','Already on your resume')+': '+proposal.alreadyPresent.join(', ');
        row.append(known);
      }

      const entries=proposal.entries ?? [proposal];
      for (const entry of entries) {
        const values=document.createElement('dl');
        values.className='mochi-proposal-values';
        for (const [key,value] of Object.entries(entry.fields)) {
          const label=document.createElement('dt');
          label.textContent=key==='body' ? text('agentLetter') : text('agentField.'+key,key);
          const item=document.createElement('dd');
          item.lang='en';
          item.textContent=value;
          if (typeof proposal.previousFields?.[key]==='string' && proposal.previousFields[key]!==value) {
            const previous=document.createElement('span');
            previous.className='mochi-field-previous';
            previous.textContent=text('draftCurrent')+' · '+proposal.previousFields[key];
            item.prepend(previous);
          }
          values.append(label,item);
        }
        row.append(values);
      }
      if (proposal.employerSite) {
        const note=document.createElement('p');
        note.className='mochi-employer-note';
        const source=document.createElement('a');
        source.className='text-link';
        source.href=proposal.employerSite.source;
        source.target='_blank';
        source.rel='noopener noreferrer';
        source.textContent=text('agentEmployerSource');
        note.append(text(proposal.employerSite.usesPublicName?'agentEmployerPublicName':'agentEmployerConfirmedName'),source);
        row.append(note);
      }
      if (previousValue && previousValue !== Object.values(proposal.fields)[0]) {
        const previous=document.createElement('details');
        previous.className='mochi-draft-previous';
        previous.open=Boolean(proposal.passageId);
        const summary=document.createElement('summary');
        summary.textContent=text('draftCurrent');
        const value=document.createElement('p');
        value.textContent=previousValue;
        previous.append(summary,value);
        row.append(previous);
      }
      const evidence=document.createElement('details');
      evidence.className='mochi-draft-previous';
      const evidenceToggle=document.createElement('summary');
      evidenceToggle.textContent=text('agentEvidence');
      const evidenceList=document.createElement('ul');
      for (const quote of new Set(entries.flatMap(entry=>Object.values(entry.evidence)))) {
        const item=document.createElement('li');
        item.textContent=quote;
        evidenceList.append(item);
      }
      evidence.append(evidenceToggle,evidenceList);
      row.append(evidence);
      const suggestionOptions=[];
      if (proposal.token && proposal.suggestions?.length) {
        const options=document.createElement('fieldset');
        options.className='mochi-draft-previous mochi-suggestions';
        const legend=document.createElement('legend');
        legend.textContent=text('confirmSuggestions');
        options.append(legend);
        for (const value of proposal.suggestions) {
          const label=document.createElement('label');
          label.className='mochi-draft-option';
          const box=document.createElement('input');
          box.type='checkbox';
          suggestionOptions.push(box);
          label.append(box,document.createTextNode(value));
          options.append(label);
        }
        row.append(options);
      }

      const status=document.createElement('p');
      status.className='mochi-proposal-status';
      status.setAttribute('role','status');
      status.hidden=true;
      const showResult=(key)=>{status.hidden=false;status.textContent=text(key);};
      const actions=document.createElement('div');
      actions.className='mochi-controls';
      const link=document.createElement('a');
      link.className='btn btn-secondary';
      link.href=proposal.url;
      link.textContent=text('agentOpen');
      link.dataset.priceBase=link.textContent;
      const discard=document.createElement('button');
      discard.className='btn btn-ghost';
      discard.type='button';
      discard.textContent=text('agentDiscard');
      discard.addEventListener('click',()=>{
        if (latestProposal===proposal) {latestProposal=null;storeConversation();}
        row.remove();
        update();
        (composer.hidden ? panel.querySelector('h2') : message).focus({preventScroll:true});
        tell(text('draftDiscarded'));
      });

      if (proposal.token || localLetter) {
        const apply=document.createElement('button');
        apply.type='submit';
        apply.className='btn btn-primary';
        apply.textContent=text(localLetter ? 'agentUseLetter' : 'agentApply');
        let confirmation;
        if (proposal.confirmation) {
          const label=document.createElement('label');
          label.className='mochi-draft-option mochi-proposal-confirm';
          confirmation=document.createElement('input');
          confirmation.type='checkbox';
          confirmation.required=true;
          label.append(confirmation,document.createTextNode(text(proposal.confirmation==='company'?'agentCheckCompany':'agentCheckReferee')));
          row.append(label);
        }
        actions.append(apply,discard);
        let pending=false;
        row.addEventListener('submit',async event=>{
          event.preventDefault();
          if (pending || (confirmation && !confirmation.checked)) return;
          pending=true;
          discard.disabled=true;
          apply.setAttribute('aria-disabled','true');
          showResult('agentSaving');
          const request=()=>Api.applyMochiProposal({proposal:proposal.token,confirmed:confirmation?.checked===true,
            ...(suggestionOptions.length?{includeSuggestions:suggestionOptions.flatMap((box,index)=>box.checked?[index]:[])}:{})});
          const letterEditor=screen==='cover-letters' && proposal.section==='letter' && window.ReGenMochiLetter;
          try {
            const result=letterEditor ? await letterEditor.apply(proposal,request,activeLetter?.body)
              : screen==='builder' && proposal.section!=='letter' && typeof Stepper!=='undefined'
                ? await Stepper.applyMochi(proposal,request) : await request();
            if (result.success) {
              if (Object.hasOwn(result,'conversation')) savedConversation=result.conversation;
              if (latestProposal===proposal) {latestProposal=null;storeConversation();}
              showResult(result.draft?'agentAddedToDraft':'agentApplied');
              if (confirmation) confirmation.closest('label').remove();
              if (suggestionOptions.length) suggestionOptions[0].closest('fieldset').remove();
              actions.replaceChildren(...(result.draft?[discard]:[link,discard]));
              if (row.isConnected && open()) (result.draft?discard:link).focus({preventScroll:true});
              window.dispatchEvent(new CustomEvent('regen:mochi-saved'));
              return;
            }
            const invalid=['invalid','expired','stale'].includes(result.reason)||result.code==='DOCUMENT_RECOVERED';
            showResult(invalid?'agentStale':result.reason==='dirty'?'agentDirty':result.status===403?'agentAccess':'agentSaveFailed');
          } catch {
            showResult('agentSaveFailed');
          } finally {
            pending=false;
            discard.disabled=false;
            apply.removeAttribute('aria-disabled');
          }
        });
      } else {
        showResult(({choose_letter:'agentChooseLetter',no_resume:'agentNoResume',section_limit:'agentLimit',duplicate:'agentDuplicate',access:'agentAccess',ambiguous_education:'agentAmbiguousEducation'})[proposal.reason]||'agentSaveFailed');
        if (proposal.fields.body) {
          const copy=document.createElement('button');
          copy.type='button';
          copy.className='btn btn-primary';
          copy.textContent=text('agentCopy');
          copy.addEventListener('click',async()=>{
            try { await navigator.clipboard.writeText(proposal.fields.body); showResult('agentCopied'); }
            catch {
              const range=document.createRange();
              range.selectNodeContents(row.querySelector('.mochi-proposal-values dd'));
              window.getSelection()?.removeAllRanges();
              window.getSelection()?.addRange(range);
            }
          });
          actions.append(copy);
        }
        actions.append(link,discard);
      }
      row.append(status,actions);
      appendToLog(history,row,{alignStart:true});
    }

    function localReply(prompt) {
      const ms=chatLanguage(prompt)!=='en';
      const name=profile.nickname? ', '+profile.nickname : '';
      if (assist?.outside(prompt)) return {reply:ms?'Kalau ini projek awak, jom cerita apa yang awak bina. Mochi boleh bantu terangkan sumbangan awak untuk resume atau interview.':'If this is your project, tell me what you built. I can help explain your contribution for a resume or interview.',mood:'curious'};
      if (/^(?:thank(?:s| you)|tq|terima kasih|nice|okay thanks|ok thanks)[.!\s]*$/i.test(prompt)) {
        return {reply:ms?'Sama-sama'+name+'.':'You’re welcome'+name+'.',mood:'bright'};
      }
      if (/\b(reject\w*|failed|sad|down|disappoint\w*|kecewa|gagal|sedih)\b/i.test(prompt)) {
        return {reply:ms?'Bunyinya memang berat'+name+'. Nak kita pilih satu langkah kecil untuk seterusnya?':'That sounds rough'+name+'. Want to pick one small next step together?',mood:'sad'};
      }
      if (/\b(joke|laugh|funny|haha\w*|kelakar|lawak)\b/i.test(prompt)) {
        const jokes=ms?['Kenapa resume bawa payung? Sebab nak hadapi hujan soalan!','Kenapa surat iringan tersenyum? Sebab akhirnya jumpa padanan!']
          : ['Why did the resume take a nap? It had too many outstanding positions.','Why did the cover letter blush? It found a perfect match.','I tried to write a one-line resume joke. It needed a second draft.'];
        return {reply:jokes[localJoke++%jokes.length],mood:'laugh'};
      }
      if (/\b(got the job|got an offer|passed|hired|dapat kerja|berjaya)\b/i.test(prompt)) {
        return {reply:ms?'Wah, tahniah'+name+'! Itu satu langkah besar.':'That’s worth celebrating'+name+'! What are you most excited about?',mood:'bright'};
      }
      if (/\b(where am i|what am i doing|kat mana|di mana)\b/i.test(prompt)) {
        return {reply:(ms?'Sekarang kita di: ':'We’re here: ')+locationName()+'.',mood:'curious'};
      }
      if (/^(?:hi|hai|hello|hey|helo|salam|apa khabar)\b/i.test(prompt)||/\b(?:tickle|geli|geletek|meow|comel|cute|good cat|miss you|sayang|rindu)\b/i.test(prompt)) {
        return {reply:ms?'Hai'+name+'! Mochi sedia teman awak. Hari ini nak buat apa?':'Hey'+name+'! I was about to take a catnap, but you’re better company. What’s on your mind?',mood:'wave'};
      }
      if (/\b(?:interview|temu duga|temuduga)\b/i.test(prompt)) {
        return {reply:ms?'Pilih satu pengalaman yang berkait dengan jawatan. Terangkan situasi, tindakan awak dan hasilnya. Nak cuba satu soalan?':'Pick one example relevant to the role. Explain what was happening, what you did and what changed. Want to practise an interview question?',mood:'curious'};
      }
      return null;
    }
    function shareField() {
      if (!field?.isConnected||!fieldTip?.kind||field.disabled||field.readOnly) return;
      const original=field.value;
      const selected=(field.selectionEnd??0)>(field.selectionStart??0);
      let start=selected?field.selectionStart:0;
      let end=selected?field.selectionEnd:original.length;
      const portion=original.slice(start,end);
      const text=portion.trim();
      if (selected&&text) {
        start+=portion.length-portion.trimStart().length;
        end-=portion.length-portion.trimEnd().length;
      }
      if (text.length>5000) {
        tell(tx("selectPassage","Select the passage you want to work on, then share it with Mochi."));
        return;
      }
      const data={field:fieldTip.kind,text};
      if (selected) data.passage=true;
      if (fieldTip.kind==='letter') {
        data.target={};
        for (const [key,id,limit] of [['role','letter-role',120],['company','letter-company',120],['description','letter-job-description',1500]]) {
          const value=document.getElementById(id)?.value.trim().slice(0,limit);
          if (value) data.target[key]=value;
        }
      }
      const prompt=message.value.trim() || (text
        ? phrase('Can you help improve this draft?','Boleh tolong kemaskan draf ini?')
        : phrase('Help me write this field from scratch.','Bantu saya tulis bahagian ini dari mula.'));
      send(prompt,{share:{data,target:{element:field,original,start,end}}});
    }

    function workspaceAction(navigation) {
      if (!navigation?.href) return null;
      const url=new URL(navigation.href,location.origin);
      if (url.origin!==location.origin || !['/builder','/cover-letters'].includes(url.pathname)) return null;
      const label=navigation.section==='letter' ? text('agentLetter') : navigation.section==='review'
        ? ReGenText.get('review.resume') : ReGenText.get('section.'+navigation.section,sections[navigation.section]);
      return {href:url.pathname+url.search,section:navigation.section,label:text('openSection').replace('{section}',label)};
    }

    async function followNavigation(navigation, action, origin) {
      if (!action || navigation.confirm || !open() || view!=='chat' || location.href!==origin || document.hidden) return;
      const url=new URL(action.href,location.origin);
      const active=screen==='builder' ? (inResumeReview()?'review':section) : screen==='cover-letters' ? 'letter' : '';
      if (url.pathname===location.pathname && active===navigation.section
          && (url.searchParams.get('new')!=='1'||location.search===url.search)) return;
      if (!canLeaveWorkspacePage()) {tell(text('saveBeforeNavigate'));return;}
      if (screen==='builder' && url.pathname==='/builder' && !inResumeReview()) {
        if (!await Stepper.openMochiSection(navigation.section)) tell(text('saveBeforeNavigate'));
        return;
      }
      reopenAt=action.href;
      storeConversation();
      location.assign(action.href);
    }

    function canLeaveWorkspacePage() {
      const unsavedForm=['support','feedback'].includes(screen)
        && [...document.querySelectorAll('main form :is(input,textarea)')].some(field=>
          !field.disabled && !['hidden','checkbox','radio'].includes(field.type) && field.value!==field.defaultValue);
      if (unsavedForm || document.querySelector('dialog[open]:not(#mochi-panel)')
          || !window.dispatchEvent(new Event('regen:before-mochi-navigation',{cancelable:true}))) return false;
      if (screen==='builder') return typeof Stepper!=='undefined' && Stepper.canNavigateForMochi();
      return screen!=='cover-letters' || !window.ReGenMochiLetter || window.ReGenMochiLetter.canNavigate();
    }

    async function send(text, {share=null,retry=false}={}) {
      text=text.trim();
      const supporting=view==='support';
      if (!text || (!supporting && (!access || !chatAllowed || isSleeping())) || writing || saving) return;
      cancelField();
      const previousRequest=retryTurn?.requestId;
      retryTurn=null;
      message.value='';fitComposer();
      tell('');
      if (!retry) append('user',text,null,null,null,supporting,true);
      if (!supporting&&/^(?:(?:mochi[, ]+)?(?:go to sleep|sleep now|good night|tidur dulu)(?:[, ]+mochi)?)[.! ]*$/i.test(text)) {
        await sleep();
        return;
      }
      const language=chatLanguage(text);
      if (screen==='dashboard' && !share && /\b(?:next step|what should i do next|langkah seterusnya)\b/i.test(text)) {
        const next=document.querySelector('#overview-next-action a.btn-primary:not([data-service-hidden]):not([data-service-unavailable])');
        if (next) {
          append('assistant',window.ReGenText.get('mochi.nextStep'),null,null,{href:next.href,label:next.textContent.trim()},supporting,true);
          emotion('bright');
          return;
        }
      }
      const starts=!!assist?.needsWriting(text,share?.data,screen);
      const revising=coaching?.draft && /\b(?:this draft|that draft|shorter|clearer|punchier|stronger|less formal|more concise|previous draft|last version|draf tadi|lebih ringkas|lebih jelas)\b/i.test(text);
      const continuing=(coaching?.kind==='question'||revising)&&!assist?.outside(text)&&!assist?.smallTalk(text);
      const drafting=retry ? retry==='writing' : Boolean(share || (coaching?.share && continuing));
      const agentFollowUp=!supporting && (agentKind==='question'||pendingAgentTurns.length>0) && !assist?.smallTalk(text) && !assist?.outside(text);
      const productHelp=!share && (supporting || (!liveAvailable && !starts && !agentFollowUp));
      const support=!productHelp?null:assist?.followUp(text,language,troubleshooting.get(supporting))
        || assist?.exportHelp(text,screen,language)
        || assist?.pageHelp(text,screen,language)||assist?.navigate(text,language)||assist?.support(text,language,starts);
      if (support?.topic) troubleshooting.set(supporting,support.topic);
      else if (!share) troubleshooting.delete(supporting);
      const guide=assist?.guide(screen,language==='auto'?'ms':language);
      const useLocal = !liveAvailable || supporting || assist?.smallTalk(text) || assist?.outside(text)
        || /^(?:i got rejected(?: today)?|saya baru kena reject|i got (?:the job|an offer))[.! ]*$/i.test(text);
      const local=share||retry||starts||!useLocal?null:localReply(text);
      if (local||support||supporting||(!liveAvailable&&!daily)) {
        if (!liveAvailable && !supporting && !support && (starts||assist?.hasResumeFacts(text)||agentFollowUp)) {
          if (pendingAgentTurns.at(-1)?.text!==text) pendingAgentTurns=[...pendingAgentTurns,{role:'user',text}].slice(-3);
          const mode=drafting?'writing':'agent';
          if (mode==='agent') retryTurn={text,mode};
          storeConversation();
          tell(textForRetry());
          update();
          return;
        }
        const reply=support||local||(guide && /\b(?:here|page|screen|sini|halaman)\b/i.test(text)
          ? {reply:guide,mood:'curious'} : {reply:phrase(
            'I’m here with you. I can help with the steps on '+locationName()+'. What would you like to do next?',
            'Saya di sini. Saya boleh bantu dengan langkah di '+locationName()+'. Apa yang awak nak buat selepas ini?'
          ),mood:'curious'});
        append('assistant',reply.reply,null,null,reply.action,supporting,true);
        emotion(reply.mood);
        return;
      }
      if (drafting&&!retry&&(share||!coaching||!continuing)) {
        coaching={request:text,focus:share?.data.field||(field?.isConnected?fieldTip?.kind:null),share,turns:[],kind:null,draft:null};
      }
      const thread=drafting?coaching:null;
      const priorAgentTurns=retry==='agent' && pendingAgentTurns.at(-1)?.text===text ? pendingAgentTurns.slice(0,-1) : pendingAgentTurns;
      const agentHistory=[...conversation,...priorAgentTurns].slice(-recentTurns);
      const letterContext=screen==='cover-letters' ? window.ReGenMochiLetter?.context() : null;
      const letterId=letterContext?.id ?? (screen==='cover-letters' ? null : rememberedLetter);
      const requestLocation=location.href;
      let navigation=null, action=null;
      if (letterContext) rememberedLetter=letterContext.id || null;
      writing=true;
      if (!thread) {
        retryTurn={text,mode:'agent'};
        storeConversation();
      }
      const controller=chatRequest=new AbortController();
      showThinking('replyWorking');
      update();
      try {
        const persistent=thread?null:savedConversation;
        const requestId=persistent && recoveredRequest?.message===text ? recoveredRequest.id
          : persistent && retry && previousRequest ? previousRequest
          : persistent ? Array.from(crypto.getRandomValues(new Uint8Array(16)),value=>value.toString(16).padStart(2,'0')).join('') : null;
        if (requestId && retryTurn) {retryTurn.requestId=requestId;storeConversation();}
        const resumeId=screen==='builder'?Number(Api.getResumeId?.()||new URLSearchParams(location.search).get('id')):0;
        const result=await Api.chatWithMochi({
          message:text,screen,section:inResumeReview()?'review':section,
          ...(thread?{
            history:thread.turns,coachingRequest:thread.request,
            ...(thread.focus?{focusField:thread.focus}:{}),
            ...(thread.share?{sharedField:thread.share.data}:{}),
            ...(thread.draft?{previousDraft:thread.draft}:{}),
            ...(useSavedResume?{useSavedResume:true}:{}),
           }:{history:agentHistory,intent:'agent',
             ...(resumeId>0?{resumeId}:{}),
             ...(persistent?{conversationId:persistent.id,conversationRevision:persistent.revision,requestId}:{}),
             ...(!persistent&&taskSeal?{taskSeal}:{}),
            language:language==='auto' ? 'ms' : language,
            ...(fieldTip?.kind && field?.isConnected?{focusField:fieldTip.kind}:{}),
            ...(letterId!==null?{letterId}:{}),
            ...(useSavedResume&&lastPassage?{lastPassage}:{}),
            ...(useSavedResume?{useSavedResume:true}:{}),
          }),
        },controller.signal);
        if (chatRequest!==controller||isSleeping()||!access) return;
        if (Object.hasOwn(result,'conversation')) savedConversation=result.conversation;
        if (Object.hasOwn(result,'taskSeal')) taskSeal=result.taskSeal;
        if (result.reason==='conversation_changed'||result.reason==='request_conflict') {
          message.value=text;fitComposer();
          tell(window.ReGenText.get('mochi.memoryChanged'));
          recoveredRequest=null;
          void refresh();
          return;
        }
        recoveredRequest=null;
        hideThinking();
        tell('');
        retryTurn=null;
        if (result.daily) setDaily(result.daily);
        if (result.reason==='package') { applyState({access:false}); return; }
        if (result.reason==='chat_package') { storeConversation(); refresh(); tell(tx("allowanceReached","You’ve reached the coaching allowance for this package.")); return; }
        if (result.reason==='asleep'||result.reason==='nap') { storeConversation(); refresh(); return; }
        navigation=result.navigation;
        action=workspaceAction(navigation);
        if (result.reason==='daily' || (result.reason==='unavailable' && action)) {
          const reply=result.reason==='daily' ? window.ReGenText.get(daily?.paused?'mochi.dailyPaused':'mochi.dailyReached') : textForRetry();
          append('assistant',reply,null,null,action,false,true);
          return;
        }
        if (result.success&&typeof result.reply==='string'&&result.reply.trim()) {
          if (result.kind!=='outside') {
            const draftedEntries=result.proposal ? (result.proposal.entries ?? [result.proposal]) : [];
            const draftText=draftedEntries.map(entry=>Object.values(entry.fields).join(' · ')).join('\n');
            const assistantText=[result.reply,result.proposal?.entryLabel,draftText].filter(Boolean).join('\n').slice(0,2400);
            const turns=[...agentHistory,{role:'user',text},{role:'assistant',text:assistantText}].slice(-recentTurns);
            conversation=turns;
            pendingAgentTurns=[];
            agentKind=result.kind;
            if (result.proposal) lastPassage=result.proposal.passageId || null;
            if (thread) {
              thread.turns=[...thread.turns,{role:'user',text},{role:'assistant',text:result.reply}].slice(-8);
              thread.kind=result.kind;
              if (result.suggestion) thread.draft=result.suggestion;
            }
          } else if (thread&&!thread.turns.length) coaching=null;
          if (result.proposal?.expiresAt && (result.proposal.token||result.proposal.mode==='newLetter')) latestProposal=result.proposal;
          if (result.supportDraft) supportDraft=result.supportDraft;
          append('assistant',result.reply,result.suggestion,thread?.share?.target,action,false,true,result.sources);
          if (result.proposal) renderAgentProposal(result.proposal,letterContext);
          if (result.supportDraft) renderSupportDraft(result.supportDraft);
          emotion(result.mood);
        } else {
          retryTurn={text,mode:thread?'writing':'agent',requestId:result.success?null:requestId};
          if (!thread&&pendingAgentTurns.at(-1)?.text!==text) pendingAgentTurns=[...pendingAgentTurns,{role:'user',text}].slice(-3);
          storeConversation();
          tell(result.reason==='busy'||result.status===429
            ? phrase('Mochi is busy. Try again in a moment.','Mochi sedang sibuk. Cuba lagi sebentar nanti.') : textForRetry());
        }
      } finally {
        if (chatRequest===controller) {
          chatRequest=null; hideThinking(); writing=false; update();
          void followNavigation(navigation,action,requestLocation);
        }
      }
    }
    function textForRetry() {
      return phrase('Mochi couldn’t finish this reply. Your message is still here. Try again in a moment.',
        'Mochi belum dapat menyiapkan balasan. Mesej anda masih di sini. Cuba lagi sebentar nanti.');
    }
    function play(move,activity=null) {
      if (!access||isSleeping()||saving) return;
      if (!move) {
        const index=playIndex++;
        if (index>=4&&playKit.activities.length) activity=playKit.activities[((index-4)*13)%playKit.activities.length];
        move=activity?.speech||playKit.moves[index%playKit.moves.length];
      }
      lastPlayAt=Date.now();
      if (activity) longActs++;
      const line=playKit.line(move,profile.language);
      if (den) denLine=line;
      emotion(move[0],activity?.duration,activity,/meow/i.test(activity?.name||'')?'long-meow':move[0]==='sleep'?'sleep':move[0]==='laugh'?'laugh':'meow');
      if (activity) playKit.perform(pet,activity);
      speak(line,'play');
    }
    async function idlePlay(move,activity) {
      const now=Date.now();
      if (naps&&activity&&longActs>=3&&now-lastNapAttempt>150000&&Math.random()<.32) {
        lastNapAttempt=now;
        if (await save({action:'nap'})&&isNapping()) {longActs=0;return;}
      }
      const context = !den && pageMove(pageReactions++);
      if (context) play(context);
      else play(move,activity);
    }
    async function wake() {
      if (isNapping()||!profile.asleep||!await save({action:'sleep',enabled:false})) return;
      const line=phrase('Yawn… I’m here again!','Haa… dah bangun!');
      if (den) denLine=line;
      emotion('wave');
      if (open()) show('chat');
      else speak(line,'play');
    }
    async function sleep() {
      if (isNapping()) return;
      cancelField();cancelChat();hideBubble();
      if(await save({action:'sleep',enabled:true})) {
        view='chat';
        update();
        if(open()) find('wake').focus({preventScroll:true});
      }
    }

    document.addEventListener('focusin',event=>{
      const target=event.target;
      if (!(target instanceof HTMLElement)||!target.closest(editors)||!target.matches('input:not([type=hidden]),textarea,select')) return;
      cancelField();
      field=target;
      fieldTip=tipFor(target);
      displayedTip=say(fieldTip.text);
      displayedModel=false;
      lastExcerpt='';
      update();
      if (chatAllowed) speak(displayedTip);
    });
    document.addEventListener('focusout',event=>{if(event.target===field) cancelField();});
    document.addEventListener('input',event=>{
      if (!access||!chatAllowed||isSleeping()||event.isComposing||event.target!==field||!fieldTip?.kind||writing||saving) return;
      cancelField();
      updateShare();
      const value=excerpt(field), tip=fieldTip;
      const local=say(localTip(tip,value));
      if (displayedTip!==local) { displayedTip=local; displayedModel=false; update(); speak(local); }
      if (!profile.live||!liveAvailable||!liveFeedback||value.length<(tip.kind==='skills'?6:24)||lastExcerpt===value||nextFieldRequest-Date.now()>2400) return;
      const ticket=fieldRevision, input=field;
      fieldTimer=setTimeout(async()=>{
        if(ticket!==fieldRevision||document.activeElement!==input||!input.isConnected||document.hidden||isSleeping()||writing||saving) return;
        const controller=fieldRequest=new AbortController();
        nextFieldRequest=Date.now()+feedbackSeconds*1000;
        lastExcerpt=value;
        try {
          const result=await Api.commentWithMochi({field:tip.kind,text:value,live:true},controller.signal);
          if(ticket!==fieldRevision||fieldRequest!==controller||document.activeElement!==input||!input.isConnected) return;
          if (result.daily) {setDaily(result.daily);update();}
          if(result.reason==='package') { applyState({access:false}); return; }
          if(result.reason==='asleep'||result.reason==='off'||result.reason==='nap') { refresh(); return; }
          if(result.success&&typeof result.comment==='string'&&result.comment.trim()) {
            displayedTip=result.comment; displayedModel=true; emotion(result.mood); speak(displayedTip,'model');
          } else if (result.status===429||['busy','unavailable','daily','chat_package'].includes(result.reason)) {
            nextFieldRequest=Math.max(nextFieldRequest,Date.now()+feedbackSeconds*1000);
          }
        } finally {if(fieldRequest===controller) fieldRequest=null;}
      },2400);
    });
    document.addEventListener('regen:section-ready',event=>{
      if (section!==event.detail?.section) {
        if (coaching?.share) cancelChat();
        coaching=null;
        if (retryTurn?.mode==='writing') retryTurn=null;
        tell('');
      }
      section=event.detail?.section||'';
      cancelField(); field=null; fieldTip=null; displayedTip='';displayedModel=false;
      hideBubble();
      update();
    });
    document.addEventListener('regen:letter-loaded',()=>{
      const id=window.ReGenMochiLetter?.context()?.id || null;
      if (id===rememberedLetter) return;
      cancelField();
      field=null;
      fieldTip=null;
      displayedTip='';
      displayedModel=false;
      if (coaching?.share) cancelChat();
      coaching=null;
      if (retryTurn?.mode==='writing') retryTurn=null;
      if (lastPassage?.startsWith('letter.')) lastPassage=null;
      rememberedLetter=id;
      storeConversation();
      tell('');
      if (open()&&view==='chat') seedChat();
      update();
    });
    document.addEventListener('regen:studio-review',()=>{hideBubble();petPosition.park();update();});
    document.addEventListener('regen:document-reading',hideBubble);
    document.addEventListener('regen:editor-moment',event=>{
      if (!access||!available||!chatAllowed||!editorReactions||isSleeping()||document.hidden||Date.now()-lastReaction<7000) return;
      const {kind,section:where}=event.detail||{};
      const label=sections[where]?window.ReGenText?.get('section.'+where,sections[where])??sections[where]:tx("thisSection","this section");
      const reactions={
        blocked:['startle',`Eh awak, kejap! ${label} ada ruangan yang belum siap. Mochi tunggu sini.`,
          `Wait up! A field in ${label} still needs you.`,`Kejap! Ada ruangan dalam ${label} yang belum lengkap.`],
        skipped:['sneak',`Eh, ${label} kosong lagi. Mochi nampak tau 👀 Kalau tak relevan, skip je.`,
          `I saw that empty ${label} section 👀 It’s fine to skip it if it doesn’t fit.`,`Eh, ${label} masih kosong. Kalau tak berkaitan, boleh langkau.`],
        review:['proud','Wah dah sampai review! Mochi nak buat victory lap.','You made it to review! Time for a victory lap.','Dah sampai semakan! Mochi nak pusing satu kali.'],
        'letter-saved':['purr','Cover letter dah save. Wah, pandai nyaa!','Cover letter saved. Look at you go!','Surat iringan dah disimpan. Wah, pandainya!'],
      };
      let move=reactions[kind];
      if (kind==='completed') {
        if (praised.has(where)) return;
        praised.add(where);
        move=++reactionCount%2?['proud',`Wah, pandai nyaa! ${label} dah siap. Mochi nak jadi macam awak jugakkk.`,
          `Look at you go! ${label} is done. I want to be like you when I grow up.`,`Wah, pandainya! ${label} dah siap.`]:
          ['purr','Okay nice, satu lagi section settle. Mochi proud kejap.', 'Another section done. I’m proud of you.', 'Satu lagi bahagian siap. Mochi bangga!'];
      }
      if (!move) return;
      lastReaction=Date.now();
      if (open()&&view==='chat') append('assistant',playKit.line(move,profile.language));
      play(move);
    });

    document.addEventListener('click',async event=>{
      const button=event.target.closest('button');
      if (!button) return;
      if (button===visibility) {
        mascotHidden=!mascotHidden;
        try { localStorage.setItem(visibilityKey,mascotHidden?'1':'0'); } catch {}
        hideBubble();
        playKit.stop(pet);
        update();
        return;
      }
      if(button.matches('[data-mochi-open]')) { if(open()) close(); else show(access===null || (access && (chatAllowed||hasProposals())) ? 'chat' : 'support',button); return; }
      if(!button.closest('#mochi-panel, [data-mochi-float], [data-mochi-den]')) return;
      if(button.matches('[data-mochi-close]')) {close();return;}
      if(button.matches('[data-mochi-support]')) {show('support',button);return;}
      if(button.matches('[data-mochi-back-chat]')) {show('chat',button);return;}
      if(button.matches('[data-mochi-options-button]')) {show(view==='options'?'chat':'options',button);return;}
      if ((button===soundButton||button===roomSound)&&allowSound) {await playKit.toggleSound();update();return;}
      if(button.matches('[data-mochi-kenal]')) {show('intro',button);return;}
      if(button.matches('[data-mochi-skip]')) {
        const wasOpen=open();
        hideBubble();
        if(await save({action:'skip'})&&wasOpen) show('chat');
        return;
      }
      if(button.matches('[data-mochi-sleep]')) {
        await sleep();
        return;
      }
      if (activitySelect&&button.matches('[data-mochi-play-activity],[data-mochi-surprise]')) {
        const index=button.matches('[data-mochi-surprise]')?Math.floor(Math.random()*playKit.activities.length):Number(activitySelect.value);
        const activity=playKit.activities[index];
        if (activity) {activitySelect.value=String(index);play(activity.speech,activity);}
        return;
      }
      if (button===pet&&isNapping()) {if(!den) show('chat',button);return;}
      if(button.matches('[data-mochi-wake]')||button===pet&&profile.asleep) {
        await wake();
        return;
      }
      if (button===pet) {
        if (access) play(event.detail>1?playKit.moves[2]:(!den && pageMove(pageReactions++)) || undefined);
        else if (available) { denLine=teaser; emotion('laugh'); speak(teaser,'teaser'); }
        return;
      }
      if(button===liveButton) {
        cancelField();
        if(await save({action:'live',enabled:!profile.live})) tell(profile.live?tx("liveOn","Live field feedback is on."):tx("liveOff","Live field feedback is off."));
        return;
      }
      if (button===find('memory')) {
        if (savedConversation) {
          clearFrom=view;
          show('clear');
        } else if (await setMemory(true)) update();
        return;
      }
      if(button.matches('[data-mochi-forget]')) {
        if(await save({action:'forget'})) {
          savedConversation=null;
          recoveredRequest=null;
          clearConversation();
          update();
          tell(tx("detailsCleared","I’ve cleared your saved details."));
          void refresh();
        }
        return;
      }
      if(button.matches('[data-mochi-clear]')) {
        clearFrom=view;
        show('clear');
        return;
      }
      if(button.matches('[data-mochi-cancel-clear]')) {
        show(clearFrom);
        find('clear').focus();
        return;
      }
      if(button.matches('[data-mochi-confirm-clear]')) {
        if ((savedConversation||taskSeal||latestProposal)&&!await setMemory(false)) return;
        clearConversation();
        show(chatAllowed?'chat':'options');
        tell(text('chatCleared'));
        return;
      }
      if(button.matches('[data-mochi-share]')) {shareField();return;}
      if(button.matches('[data-mochi-resume]')) {
        if (useSavedResume) {
          if ((savedConversation||taskSeal||latestProposal)&&!await setMemory(false)) return;
          clearConversation();
          seedChat();
          tell(text('chatDocumentsOff'));
        } else {
          useSavedResume=true;
          storeConversation();
          tell(text('chatDocumentsOn'));
        }
        update();
        return;
      }
      if(button.matches('[data-mochi-retry]')&&retryTurn) {
        send(retryTurn.text,{retry:retryTurn.mode});return;
      }
    });
    intro.addEventListener('submit',async event=>{
      event.preventDefault();
      if(await save({action:'introduce',details:Object.fromEntries(new FormData(intro))})) {
        show('chat');
        append('assistant',phrase((profile.nickname?'Nice to meet you, '+profile.nickname+'!':'Nice to meet you!')+' I’ll remember what you chose to share.',
          'Seronok kenal awak! Kita boleh mula bila awak sedia.'));
        emotion('bright');
      }
    });
    composer.addEventListener('submit',event=>{
      event.preventDefault();
      const notes=message.value.trim();
      send(notes);
    });
    message.addEventListener('keydown',event=>{
      if(event.key==='Enter'&&!event.shiftKey&&!event.isComposing) {event.preventDefault();composer.requestSubmit();}
    });
    // The composer grows with the message up to a few lines, then scrolls; sending returns it to one line.
    function fitComposer() {
      if (!message) return;
      // An empty composer returns to its one-line size; a long placeholder must not stretch it.
      if (!message.value) {message.style.height='';message.style.overflowY='hidden';return;}
      message.style.height='auto';
      const limit=parseFloat(getComputedStyle(message).maxHeight)||140;
      message.style.height=Math.min(message.scrollHeight,limit)+'px';
      message.style.overflowY=message.scrollHeight>limit?'auto':'hidden';
    }
    message.addEventListener('input',fitComposer);
    window.addEventListener('resize',fitComposer,{passive:true});
    panel.addEventListener('keydown',event=>{
      if(event.key==='Escape' && !event.defaultPrevented){
        event.preventDefault();event.stopPropagation();
        if (view==='clear') {show(clearFrom);find('clear').focus();}
        else close();
      }
    });
    panel.addEventListener('cancel',event=>{event.preventDefault();close();});
    let policyTimer;
    window.addEventListener('regen:live-change',event=>{
      if (!['features','store'].includes(event.detail?.topic)) return;
      clearTimeout(policyTimer);
      policyTimer=setTimeout(refresh,180);
    });
    window.addEventListener('storage',event=>{
      if (event.key!==visibilityKey) return;
      mascotHidden=event.newValue==='1';
      hideBubble();
      update();
    });
    window.addEventListener('regen:session-expired',()=>{applyState({access:false,available:false});hideBubble();});
    window.addEventListener('regen:logged-out',()=>{clearConversation();chatScope=null;});
    window.addEventListener('regen:session-restored',refresh);
    channel?.addEventListener('message',event=>{if(event.data==='changed') refresh();});
    document.addEventListener('visibilitychange',()=>{if(document.hidden) {cancelField();hideBubble();playKit.stopSound();}});
    reducedMotion.addEventListener('change',update);
    document.addEventListener('regen:studio-focus',event=>{
      if (event.detail.active) hideBubble();
      else petPosition.constrain();
    });
    window.addEventListener('pagehide',()=>{
      const letter=screen==='cover-letters' ? window.ReGenMochiLetter?.context() : null;
      if (letter) rememberedLetter=letter.id || null;
      if (transcript.length || useSavedResume || rememberedLetter || message.value) storeConversation();
      cancelField();cancelChat();
    });
    window.addEventListener('pageshow',event=>{
      if (event.persisted) {restoreOnStatus=true;refresh();}
    });
    let frame=0;
    const header=document.querySelector('.workbench-header,.workspace-header');
    if (heading&&'IntersectionObserver' in window) {
      new IntersectionObserver(([entry])=>{
        dockVisible=entry.intersectionRatio>=.65;
        updateOpeners();
        if (!dockVisible) hideBubble();
      },{rootMargin:'-76px 0px -84px',threshold:.65}).observe(heading);
      dockedLayout.addEventListener('change',updateOpeners);
    }
    const position=()=>{
      cancelAnimationFrame(frame);
      frame=requestAnimationFrame(()=>{
        const vv=window.visualViewport, usable=vv?.scale===1;
        const height=usable?vv.height:innerHeight, top=usable?vv.offsetTop:0;
        const inset=Math.max(0,innerHeight-height-top);
        const headerFloor=Math.max(8,(header?.getBoundingClientRect().bottom??0)-top+8);
        panel.style.setProperty('--mochi-header-floor',Math.ceil(headerFloor)+'px');
        document.documentElement.style.setProperty('--mochi-viewport-inset',Math.round(inset)+'px');
        document.documentElement.style.setProperty('--mochi-visible-height',Math.round(height)+'px');
        floating.dataset.keyboard=String(inset>90);
      });
    };
    window.visualViewport?.addEventListener('resize',position);
    window.visualViewport?.addEventListener('scroll',position);
    window.addEventListener('resize',position);
    window.addEventListener('scroll',()=>{if(open())position();},{passive:true});
    if ('ResizeObserver' in window) {
      const viewportObserver=new ResizeObserver(()=>{
        position();
        petPosition.constrain();
      });
      if (header) viewportObserver.observe(header);
      if (!den) viewportObserver.observe(stage);
    }
    position();
    update();
    refresh();
    setInterval(()=>{if(!document.hidden&&(open()||scheduled||!window.ReGenLive?.connected))refresh();},90000);
    playKit.idle(pet,()=>access&&(den||!mascotHidden)&&!pet.closest('[data-mochi-dragging]')&&autoplay&&!isSleeping()&&!open()&&!saving&&mood==='curious'&&Date.now()>=playingUntil&&Date.now()-lastPlayAt>4400
      && !document.activeElement?.matches('input,textarea,select,[contenteditable="true"]'),idlePlay,()=>health,!!den,()=>pace);
  }

  if (document.readyState!=='complete') document.addEventListener('DOMContentLoaded',init,{once:true});
  else init();
})();
