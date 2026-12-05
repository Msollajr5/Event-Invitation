/**
 * LEULA EVENTS — INVITATION TEMPLATE GALLERY & 15-CARD EDITOR
 * Connects to api/invite_site.php and InviteEngine.
 */
(function () {
  'use strict';

  const E = window.InviteEngine;
  const BOOT = window.INVITE_STUDIO_BOOT || {};
  const API = BOOT.apiUrl || 'api/invite_site.php';

  let csrf = BOOT.csrf || '';
  let view = BOOT.initialView || 'gallery'; // 'gallery' | 'editor'
  let eventId = Number(BOOT.eventId || 0);
  let currentEvent = null;
  let guests = [];
  let activeGuestToken = '';
  let templateId = 'jasmine_green';
  let userPickedTemplate = false;
  let content = E.defaultContent('wedding');
  let siteMeta = null; // { slug, status, version, public_url, published_at }
  let guestbookRows = [];
  let openCards = { basic: true };
  let zoom = 100;
  let editMode = 'split'; // 'split' | 'edit' | 'preview'
  let filterCat = 'all';
  let filterStyle = 'all';
  let filterSearch = '';
  let previewTimer = null;
  let loadSeq = 0;

  const $ = (id) => document.getElementById(id);
  const esc = E.esc;

  // ------------------------------------------------------------------
  // Save Status Pill & Notifications
  // ------------------------------------------------------------------
  function setSaveStatus(kind, text) {
    const el = $('isSaveStatus');
    if (!el) return;
    el.className = 'is-save-pill' + (kind ? ' is-' + kind : '');
    el.textContent = text;
  }
  function toast(msg, type) {
    if (window.Toast && typeof window.Toast[type || 'info'] === 'function') {
      window.Toast[type || 'info'](msg);
    } else {
      console.log('[Studio]', type || 'info', msg);
    }
  }

  // ------------------------------------------------------------------
  // Load Event + Draft from DB
  // ------------------------------------------------------------------
  async function loadEvent(eid, opts) {
    opts = opts || {};
    const nextEventId = Number(eid || eventId);
    if (!nextEventId) return;
    if (previewTimer) { clearTimeout(previewTimer); previewTimer = null; }
    if (nextEventId !== eventId) {
      userPickedTemplate = false;
    }
    eventId = nextEventId;
    const reqSeq = ++loadSeq;
    setSaveStatus('saving', 'Loading…');
    try {
      const r = await fetch(`${API}?action=load&event_id=${encodeURIComponent(eventId)}`, { credentials: 'same-origin' });
      const d = await r.json();
      if (reqSeq !== loadSeq) return; // Ignore stale response if user switched events
      if (!r.ok || !d.success) throw new Error(d.error || 'Failed to load event');
      if (d.csrf) csrf = d.csrf;
      currentEvent = d.event;
      guests = d.guests || [];
      guestbookRows = d.guestbook || [];
      siteMeta = d.site || null;
      activeGuestToken = guests.length ? (guests[0].qr_token || '') : '';

      if (siteMeta && siteMeta.content && Object.keys(siteMeta.content).length) {
        if (!opts.keepTemplate && !userPickedTemplate) templateId = siteMeta.template_id || templateId;
        // Deep-clone per-event content so editing one event never collides with another
        content = E.normalizeContent(JSON.parse(JSON.stringify(siteMeta.content)));
        if (userPickedTemplate) {
          content.style.accent = '';
          content.style.fontPair = '';
        }
        setSaveStatus('saved', `Saved · v${siteMeta.version}`);
      } else {
        content = E.contentFromEvent(currentEvent);
        if (!opts.keepTemplate && !userPickedTemplate) {
          const match = E.TEMPLATES.find((t) => t.category === content.eventType);
          if (match) templateId = match.id;
        }
        setSaveStatus('', 'Unsaved');
      }

      syncGuestDropdown();
      syncTopbar();
      if (view === 'editor' || view === 'upload') {
        if (view === 'upload') renderUploadCardPanel();
        else renderCards();
        renderLivePreview();
      } else {
        renderGallery();
      }
      if (history && history.replaceState) {
        try { history.replaceState(null, '', `invitation_studio.php?event_id=${eventId}&view=${view}`); } catch (e) {}
      }
    } catch (err) {
      setSaveStatus('error', 'Load failed');
      toast(err.message || 'Could not load event.', 'error');
    }
  }

  function syncGuestDropdown() {
    const sel = $('isGuestSelect');
    if (!sel) return;
    sel.innerHTML = '<option value="">General invitation (no specific guest)</option>';
    guests.forEach((g) => {
      const opt = document.createElement('option');
      opt.value = g.qr_token || '';
      opt.textContent = `${g.full_name}${g.category_name ? ' (' + g.category_name + ')' : ''}`;
      if (g.qr_token && g.qr_token === activeGuestToken) opt.selected = true;
      sel.appendChild(opt);
    });
  }

  function syncTopbar() {
    const pubLink = $('isPublicLinkBtn');
    if (pubLink) {
      if (siteMeta && (activeGuestToken || siteMeta.public_url)) {
        pubLink.style.display = 'inline-flex';
        pubLink.href = activeGuestToken
          ? `pass.php?token=${encodeURIComponent(activeGuestToken)}`
          : siteMeta.public_url;
      } else {
        pubLink.style.display = 'none';
      }
    }
    const tplLabel = $('isActiveTplName');
    if (tplLabel) {
      const t = E.TEMPLATE_MAP[templateId] || E.TEMPLATES[0];
      tplLabel.textContent = t.name;
    }
    const langSel = $('isLangSelect');
    if (langSel) langSel.value = (content && content.lang === 'sw') ? 'sw' : 'en';
    const btnGal = $('isBtnViewGallery');
    const btnEd = $('isBtnViewEditor');
    const btnUp = $('isBtnViewUpload');
    if (btnGal) btnGal.classList.toggle('is-btn-accent', view === 'gallery');
    if (btnEd) btnEd.classList.toggle('is-btn-accent', view === 'editor');
    if (btnUp) btnUp.classList.toggle('is-btn-accent', view === 'upload');
  }

  function switchView(nextView) {
    view = (nextView === 'editor' || nextView === 'upload') ? nextView : 'gallery';
    if (view === 'upload') {
      if (!content.customCard) content.customCard = E.defaultContent(content.eventType).customCard;
      content.customCard.enabled = true;
    } else if (view === 'editor') {
      if (content.customCard) content.customCard.enabled = false;
    }
    $('isGallerySection').style.display = view === 'gallery' ? 'block' : 'none';
    $('isEditorSection').style.display = (view === 'editor' || view === 'upload') ? 'grid' : 'none';
    $('isBottomBar').style.display = (view === 'editor' || view === 'upload') ? 'flex' : 'none';
    syncTopbar();
    if (view === 'gallery') renderGallery();
    else if (view === 'upload') { renderUploadCardPanel(); renderLivePreview(); }
    else { renderCards(); renderLivePreview(); }
    const ep = $('isEditorPane');
    if (ep) ep.scrollTop = 0;
    if (history && history.replaceState) {
      try { history.replaceState(null, '', `invitation_studio.php?event_id=${eventId}&view=${view}`); } catch (e) {}
    }
  }

  // ------------------------------------------------------------------
  // 1. TEMPLATE GALLERY
  // ------------------------------------------------------------------
  function renderGallery() {
    const catWrap = $('isCatPills');
    if (catWrap && !catWrap.dataset.built) {
      catWrap.dataset.built = '1';
      catWrap.innerHTML = `<button type="button" class="is-cat-pill is-active" data-cat="all">All (${E.TEMPLATES.length})</button>`
        + E.CATEGORIES.map((c) => `<button type="button" class="is-cat-pill" data-cat="${c.id}">${esc(c.name)}</button>`).join('');
      catWrap.addEventListener('click', (ev) => {
        const b = ev.target.closest('[data-cat]');
        if (!b) return;
        filterCat = b.dataset.cat;
        catWrap.querySelectorAll('.is-cat-pill').forEach((x) => x.classList.toggle('is-active', x === b));
        renderGalleryCards();
      });
    }
    const stSel = $('isStyleFilter');
    if (stSel && !stSel.dataset.built) {
      stSel.dataset.built = '1';
      stSel.innerHTML = '<option value="all">All design styles</option>'
        + E.STYLES.map((s) => `<option value="${s.id}">${esc(s.name)}</option>`).join('');
      stSel.addEventListener('change', () => { filterStyle = stSel.value; renderGalleryCards(); });
    }
    renderGalleryCards();
  }

  function renderGalleryCards() {
    const grid = $('isTplGrid');
    if (!grid) return;
    const q = filterSearch.trim().toLowerCase();
    const list = E.TEMPLATES.filter((t) => {
      if (filterCat !== 'all' && t.category !== filterCat) return false;
      if (filterStyle !== 'all' && t.style !== filterStyle) return false;
      if (q) {
        const catName = (E.CATEGORIES.find((c) => c.id === t.category) || {}).name || '';
        const stName = (E.STYLES.find((s) => s.id === t.style) || {}).name || '';
        const hay = `${t.name} ${t.description} ${catName} ${stName}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });

    if (!list.length) {
      grid.innerHTML = '<div style="grid-column:1/-1;text-align:center;padding:36px;color:#A1A1AA;">No templates match your filter. Try clearing the search or choosing another category.</div>';
      return;
    }

    function getEventPreviewContent(t) {
      const data = (currentEvent && currentEvent.title) ? E.contentFromEvent(currentEvent) : E.sampleContent(t);
      if (content && content.lang === 'sw') E.applyLanguage(data, 'sw');
      return data;
    }

    const activeGuest = guests.find((g) => g.qr_token === activeGuestToken) || null;
    const guestObj = activeGuest ? { name: activeGuest.full_name, token: activeGuest.qr_token, ref: activeGuest.reference_code || '', category: activeGuest.category_name || '', permitted: activeGuest.permitted_attendees } : null;

    grid.innerHTML = list.map((t) => {
      const cat = (E.CATEGORIES.find((c) => c.id === t.category) || {}).name || t.category;
      const sty = (E.STYLES.find((s) => s.id === t.style) || {}).name || t.style;
      const thumb = E.render(getEventPreviewContent(t), t.id, { mode: 'thumb', guest: guestObj });
      const active = t.id === templateId ? ' style="border-color:#E11D74;"' : '';
      return `<article class="is-tpl-card"${active}>
        <div class="is-tpl-thumb" data-tpl-preview="${t.id}" onclick="window.InviteStudio.previewTemplate('${t.id}')" style="cursor:pointer;" title="Click to preview ${esc(t.name)}">${thumb}</div>
        <div class="is-tpl-info">
          <h3>${esc(t.name)}</h3>
          <div class="is-tpl-tags">
            <span class="is-tag">${esc(cat)}</span>
            <span class="is-tag">${esc(sty)}</span>
          </div>
          <p style="margin:0;font-size:0.75rem;color:#A1A1AA;line-height:1.4;">${esc(t.description)}</p>
          <div class="is-tpl-actions">
            <button type="button" class="is-btn is-btn-sm" data-tpl-preview="${t.id}" onclick="window.InviteStudio.previewTemplate('${t.id}')">Preview</button>
            <button type="button" class="is-btn is-btn-sm is-btn-accent" data-tpl-use="${t.id}" onclick="window.InviteStudio.selectTemplate('${t.id}')">Use Template</button>
          </div>
        </div>
      </article>`;
    }).join('');
  }

  function openTemplatePreview(tid, useCurrentContent) {
    const t = E.TEMPLATE_MAP[tid] || E.TEMPLATES[0];
    let data;
    if (useCurrentContent) {
      data = content;
    } else if (currentEvent && currentEvent.title) {
      data = E.contentFromEvent(currentEvent);
    } else {
      data = E.sampleContent(t);
    }
    const modal = $('isPreviewModal');
    const body = $('isPreviewModalBody');
    const title = $('isPreviewModalTitle');
    const useBtn = $('isPreviewModalUse');
    title.textContent = `${t.name} — Live Preview`;
    useBtn.style.display = useCurrentContent ? 'none' : 'inline-flex';
    useBtn.dataset.tid = t.id;

    const activeGuest = guests.find((g) => g.qr_token === activeGuestToken) || null;
    const shareUrl = siteMeta && siteMeta.public_url ? siteMeta.public_url : '';
    const appBase = (BOOT.appUrl || '').replace(/\/+$/, '');
    const passUrl = activeGuestToken ? `${appBase ? appBase + '/' : ''}pass.php?token=${encodeURIComponent(activeGuestToken)}` : '';
    body.innerHTML = E.render(data, t.id, {
      mode: 'preview',
      showEnvelope: useCurrentContent && data.sections.envelope && data.sections.envelope.enabled,
      guest: activeGuest ? { name: activeGuest.full_name, token: activeGuest.qr_token, ref: activeGuest.reference_code || '', category: activeGuest.category_name || '', permitted: activeGuest.permitted_attendees } : null,
      shareUrl,
      passUrl
    });
    E.mount(body, { mode: 'preview', content: data, slug: siteMeta ? siteMeta.slug : '', api: API });
    modal.classList.add('is-open');
  }

  function selectTemplate(tid) {
    if (!E.TEMPLATE_MAP[tid]) return;
    userPickedTemplate = true;
    templateId = tid;
    const t = E.TEMPLATE_MAP[tid];
    if (content.customCard) content.customCard.enabled = false;
    content.style.accent = '';
    content.style.fontPair = '';
    setSaveStatus('', 'Unsaved changes');
    switchView('editor');
    toast(`Opened template "${t.name}" — click Save for Digital Pass when ready.`, 'success');
  }

  // ------------------------------------------------------------------
  // 2. LIVE PREVIEW
  // ------------------------------------------------------------------
  function schedulePreview() {
    setSaveStatus('', 'Unsaved changes');
    clearTimeout(previewTimer);
    previewTimer = setTimeout(renderLivePreview, 80);
  }

  function renderLivePreview() {
    const stage = $('isPreviewStage');
    if (!stage) return;
    const activeGuest = guests.find((g) => g.qr_token === activeGuestToken) || null;
    const shareUrl = (siteMeta && siteMeta.public_url)
      ? siteMeta.public_url + (activeGuestToken ? '&g=' + encodeURIComponent(activeGuestToken) : '')
      : '';
    const appBase = (BOOT.appUrl || '').replace(/\/+$/, '');
    const passUrl = activeGuestToken ? `${appBase ? appBase + '/' : ''}pass.php?token=${encodeURIComponent(activeGuestToken)}` : '';
    stage.innerHTML = E.render(content, templateId, {
      mode: 'editor',
      guest: activeGuest ? { name: activeGuest.full_name, token: activeGuest.qr_token, ref: activeGuest.reference_code || '', category: activeGuest.category_name || '', permitted: activeGuest.permitted_attendees } : null,
      shareUrl,
      passUrl
    });
    E.mount(stage, { mode: 'editor', content, slug: siteMeta ? siteMeta.slug : '', api: API });
    stage.style.transform = `scale(${zoom / 100})`;
    syncTopbar();
  }

  // ------------------------------------------------------------------
  // 3. 15 COLLAPSIBLE CONTENT CARDS
  // ------------------------------------------------------------------
  function cardShell(key, bodyHtml, opts) {
    opts = opts || {};
    const meta = E.SECTION_META[key];
    const sec = content.sections[key];
    const isOpen = !!openCards[key];
    const flowIdx = content.order.indexOf(key);
    const orderBtns = flowIdx >= 0 ? `<span class="is-order-btns">
      <button type="button" class="is-icon-btn" data-move="${key}" data-dir="-1" title="Move section up" ${flowIdx === 0 ? 'disabled' : ''}>↑</button>
      <button type="button" class="is-icon-btn" data-move="${key}" data-dir="1" title="Move section down" ${flowIdx === content.order.length - 1 ? 'disabled' : ''}>↓</button>
    </span>` : '';
    const toggle = opts.noToggle ? '' : `<label class="is-switch" title="Enable or disable section"><input type="checkbox" data-toggle-sec="${key}" ${sec.enabled ? 'checked' : ''}><span></span></label>`;
    return `<div class="is-card ${isOpen ? 'is-open' : ''} ${!sec.enabled && !opts.noToggle ? 'is-disabled' : ''}" data-card="${key}">
      <div class="is-card-head" data-acc="${key}">
        <div class="is-card-title"><span class="is-card-ico">${meta.icon}</span><span>${esc(meta.label)}</span></div>
        <div class="is-card-right">${orderBtns}${toggle}<span style="color:#71717A;font-size:0.8rem;">${isOpen ? '▾' : '▸'}</span></div>
      </div>
      <div class="is-card-body">${bodyHtml}</div>
    </div>`;
  }

  function fieldText(label, path, val, placeholder) {
    return `<div class="is-field"><label>${esc(label)}</label><input class="is-input" type="text" data-bind="${path}" value="${esc(val || '')}" placeholder="${esc(placeholder || '')}"></div>`;
  }
  function fieldArea(label, path, val, placeholder, rows) {
    return `<div class="is-field"><label>${esc(label)}</label><textarea class="is-textarea" rows="${rows || 2}" data-bind="${path}" placeholder="${esc(placeholder || '')}">${esc(val || '')}</textarea></div>`;
  }

  function renderStyleCard() {
    const t = E.TEMPLATE_MAP[templateId] || E.TEMPLATES[0];
    const fontOpts = (t.fontsAllowed || Object.keys(E.FONTS)).map((fk) => {
      const f = E.FONTS[fk];
      return f ? `<option value="${fk}" ${(content.style.fontPair || t.fonts) === fk ? 'selected' : ''}>${esc(f.label)}</option>` : '';
    }).join('');
    return `<div class="is-card is-open" style="border-color:#32243A;">
      <div class="is-card-head" style="cursor:default;">
        <div class="is-card-title"><span class="is-card-ico">🎨</span><span>Template: <strong id="isActiveTplName">${esc(t.name)}</strong></span></div>
        <button type="button" class="is-btn is-btn-sm" onclick="window.InviteStudio.openGallery()">Change Template</button>
      </div>
      <div class="is-card-body" style="display:block;">
        <div class="is-grid2">
          <div class="is-field"><label>Accent color</label><div style="display:flex;gap:6px;"><input type="color" id="isAccentColor" value="${esc(content.style.accent || t.palette.accent)}" style="width:40px;height:34px;border:none;background:none;cursor:pointer;"><button type="button" class="is-btn is-btn-sm" id="isResetAccent">Reset</button></div></div>
          <div class="is-field"><label>Typography pairing</label><select class="is-select-full" id="isFontPairSelect">${fontOpts}</select></div>
        </div>
        <div class="is-field" style="margin-top:8px;">
          <label>Card Language</label>
          <select class="is-select-full" id="isCardLangSelect">
            <option value="en" ${(content.lang || 'en') === 'en' ? 'selected' : ''}>English</option>
            <option value="sw" ${content.lang === 'sw' ? 'selected' : ''}>Kiswahili (Swahili)</option>
          </select>
        </div>
      </div>
    </div>`;
  }

  function buildCardBody(key) {
    const s = content.sections[key];
    if (key === 'basic') {
      const show = s.show || {};
      const chk = (fk, lbl) => `<label class="is-chip"><input type="checkbox" data-basic-show="${fk}" ${show[fk] !== false ? 'checked' : ''}> ${lbl}</label>`;
      const catOpts = E.CATEGORIES.map((c) => `<option value="${c.id}" ${content.eventType === c.id ? 'selected' : ''}>${esc(c.name)}</option>`).join('');
      return `<div class="is-grid2">
          ${fieldText('Event Title', 'sections.basic.eventTitle', s.eventTitle, 'e.g. Amani & Zawadi Wedding')}
          <div class="is-field"><label>Event Type</label><select class="is-select-full" data-bind="eventType">${catOpts}</select></div>
        </div>
        <div class="is-grid2">
          ${fieldText('Host Names', 'sections.basic.hostNames', s.hostNames, 'Host name or family')}
          ${fieldText('Invitation Headline', 'sections.basic.headline', s.headline, 'e.g. Together with their families')}
        </div>
        <div class="is-grid2">
          ${fieldText('Bride Name', 'sections.basic.brideName', s.brideName, 'Optional (for couple events)')}
          ${fieldText('Groom Name', 'sections.basic.groomName', s.groomName, 'Optional (for couple events)')}
        </div>
        <div class="is-grid2">
          ${fieldText('Bride Parents', 'sections.basic.brideParents', s.brideParents, 'Mr. & Mrs. …')}
          ${fieldText('Groom Parents', 'sections.basic.groomParents', s.groomParents, 'Mr. & Mrs. …')}
        </div>
        ${fieldArea('Host Description', 'sections.basic.hostDescription', s.hostDescription, 'Optional host note')}
        ${fieldArea('Custom Introduction', 'sections.basic.intro', s.intro, 'Optional opening quote or verse')}
        ${fieldArea('Invitation Message', 'sections.basic.message', s.message, 'Warm invitation wording…', 3)}
        <div class="is-field"><label>Visible fields on invitation</label><div class="is-chip-row">
          ${chk('eventTitle', 'Event title')}${chk('headline', 'Headline')}${chk('hostNames', 'Host names')}${chk('hostDescription', 'Host desc')}
          ${chk('brideName', 'Bride')}${chk('groomName', 'Groom')}${chk('brideParents', 'Bride parents')}${chk('groomParents', 'Groom parents')}
          ${chk('intro', 'Intro')}${chk('message', 'Message')}
        </div></div>`;
    }

    if (key === 'family') {
      const rows = (s.groups || []).map((g, i) => `<div class="is-subcard">
        <div class="is-subcard-head"><span>Family Section #${i + 1}</span>
          <div><button type="button" class="is-icon-btn" data-arr="family.groups" data-idx="${i}" data-act="up">↑</button>
          <button type="button" class="is-icon-btn" data-arr="family.groups" data-idx="${i}" data-act="down">↓</button>
          <button type="button" class="is-icon-btn" data-arr="family.groups" data-idx="${i}" data-act="del">✕</button></div>
        </div>
        <div class="is-grid2">
          ${fieldText('Label', `sections.family.groups.${i}.label`, g.label, 'e.g. Bride’s Family')}
          ${fieldText('Parents’ Names', `sections.family.groups.${i}.names`, g.names, 'Mr. & Mrs. …')}
        </div>
        ${fieldText('Guardians', `sections.family.groups.${i}.guardians`, g.guardians, 'Optional guardians')}
        ${fieldArea('Family Message', `sections.family.groups.${i}.message`, g.message, 'Optional message')}
      </div>`).join('');
      return `${fieldText('Section Heading', 'sections.family.title', s.title, 'Our Families')}${rows}
        <div style="margin-top:10px;display:flex;gap:6px;flex-wrap:wrap;">
          <button type="button" class="is-btn is-btn-sm" data-add="family" data-preset="Bride’s Family">+ Bride’s Family</button>
          <button type="button" class="is-btn is-btn-sm" data-add="family" data-preset="Groom’s Family">+ Groom’s Family</button>
          <button type="button" class="is-btn is-btn-sm" data-add="family" data-preset="Custom Family">+ Custom Section</button>
        </div>`;
    }

    if (key === 'announcement') {
      const rows = (s.blocks || []).map((b, i) => `<div class="is-subcard">
        <div class="is-subcard-head"><span>Announcement Block #${i + 1}</span>
          <button type="button" class="is-icon-btn" data-arr="announcement.blocks" data-idx="${i}" data-act="del">✕</button>
        </div>
        <div class="is-rt-bar">
          <button type="button" class="is-btn is-btn-sm" data-rt="bold" data-rt-target="ann_${i}"><b>B</b></button>
          <button type="button" class="is-btn is-btn-sm" data-rt="italic" data-rt-target="ann_${i}"><i>I</i></button>
          <button type="button" class="is-btn is-btn-sm" data-rt="underline" data-rt-target="ann_${i}"><u>U</u></button>
          <button type="button" class="is-btn is-btn-sm" data-rt="link" data-rt-target="ann_${i}">Link</button>
          <select class="is-select" style="padding:3px 6px;" data-bind="sections.announcement.blocks.${i}.align">
            ${['center', 'left', 'right', 'justify'].map((a) => `<option value="${a}" ${(b.align || 'center') === a ? 'selected' : ''}>${a}</option>`).join('')}
          </select>
          <input type="number" class="is-input" style="width:62px;padding:3px 6px;" min="12" max="40" data-bind="sections.announcement.blocks.${i}.size" value="${b.size || 16}" title="Font size px">
          <input type="color" data-bind="sections.announcement.blocks.${i}.color" value="${b.color || '#2F3A2F'}" style="width:30px;height:28px;border:none;background:none;" title="Text color">
        </div>
        <div id="ann_${i}" class="is-rt-area" contenteditable="true" data-rt-bind="sections.announcement.blocks.${i}.html">${E.sanitizeHtml(b.html || '')}</div>
      </div>`).join('');
      return `${fieldText('Section Heading (optional)', 'sections.announcement.title', s.title, 'Special Announcement')}${rows}
        <button type="button" class="is-btn is-btn-sm" style="margin-top:10px;" data-add="announcement">+ Add Announcement Block</button>`;
    }

    if (key === 'ceremony' || key === 'reception') {
      const items = (s.items || []).map((it, i) => `<div class="is-subcard">
        <div class="is-subcard-head"><span>${key === 'ceremony' ? 'Ceremony' : 'Reception'} #${i + 1}</span>
          <div><button type="button" class="is-icon-btn" data-arr="${key}.items" data-idx="${i}" data-act="up">↑</button>
          <button type="button" class="is-icon-btn" data-arr="${key}.items" data-idx="${i}" data-act="down">↓</button>
          <button type="button" class="is-icon-btn" data-arr="${key}.items" data-idx="${i}" data-act="del">✕</button></div>
        </div>
        <div class="is-grid2">
          ${fieldText('Title', `sections.${key}.items.${i}.title`, it.title, key === 'ceremony' ? 'Holy Matrimony' : 'Evening Reception')}
          <div class="is-field"><label>Date</label><input class="is-input" type="date" data-bind="sections.${key}.items.${i}.date" value="${esc(it.date || '')}"></div>
        </div>
        <div class="is-grid2">
          <div class="is-field"><label>Start Time</label><input class="is-input" type="time" data-bind="sections.${key}.items.${i}.start" value="${esc(it.start || '')}"></div>
          <div class="is-field"><label>End Time</label><input class="is-input" type="time" data-bind="sections.${key}.items.${i}.end" value="${esc(it.end || '')}"></div>
        </div>
        ${fieldText('Venue', `sections.${key}.items.${i}.venue`, it.venue, 'Venue name')}
        ${fieldText('Address', `sections.${key}.items.${i}.address`, it.address, 'Street, City')}
        ${fieldText('Map Link (Google Maps URL)', `sections.${key}.items.${i}.mapUrl`, it.mapUrl, 'https://maps.google.com/...')}
        ${fieldArea('Description', `sections.${key}.items.${i}.description`, it.description, 'Notes for guests')}
      </div>`).join('');
      const extra = key === 'reception'
        ? fieldArea('Welcome Message', 'sections.reception.welcome', s.welcome, 'Welcome guests to the reception')
          + fieldArea('Additional Details', 'sections.reception.details', s.details, 'Parking, children policy, etc.')
        : '';
      return `${fieldText('Section Heading', `sections.${key}.title`, s.title, key === 'ceremony' ? 'Ceremony' : 'Reception')}${extra}${items}
        <button type="button" class="is-btn is-btn-sm" style="margin-top:10px;" data-add="${key}">+ Add ${key === 'ceremony' ? 'Ceremony' : 'Reception'}</button>`;
    }

    if (key === 'gallery') {
      const layouts = [['grid', 'Grid'], ['masonry', 'Masonry'], ['slideshow', 'Slideshow'], ['fade', 'Fade Downward'], ['carousel', 'Carousel'], ['full', 'Full-width'], ['polaroid', 'Polaroid']];
      const photos = (s.photos || []).map((p, i) => `<div class="is-photo-row">
        <div class="is-photo-thumb"><img src="${esc(p.url)}" alt="" style="object-position:${p.fx || 50}% ${p.fy || 50}%;transform:scale(${p.zoom || 1});"></div>
        <div>
          <div style="display:flex;justify-content:space-between;gap:6px;margin-bottom:6px;">
            <span style="font-size:0.74rem;color:#A1A1AA;">Photo #${i + 1}</span>
            <div style="display:flex;gap:4px;">
              <button type="button" class="is-icon-btn" data-replace-photo="${i}" title="Replace photo">↻</button>
              <button type="button" class="is-icon-btn" data-arr="gallery.photos" data-idx="${i}" data-act="up">↑</button>
              <button type="button" class="is-icon-btn" data-arr="gallery.photos" data-idx="${i}" data-act="down">↓</button>
              <button type="button" class="is-icon-btn" data-arr="gallery.photos" data-idx="${i}" data-act="del">✕</button>
            </div>
          </div>
          <input class="is-input" type="text" placeholder="Caption (optional)" data-bind="sections.gallery.photos.${i}.caption" value="${esc(p.caption || '')}" style="margin-bottom:6px;">
          <div class="is-grid2">
            <label style="font-size:0.68rem;color:#A1A1AA;">Focal X (${p.fx || 50}%)<input type="range" min="0" max="100" data-bind="sections.gallery.photos.${i}.fx" value="${p.fx || 50}" style="width:100%;"></label>
            <label style="font-size:0.68rem;color:#A1A1AA;">Focal Y (${p.fy || 50}%)<input type="range" min="0" max="100" data-bind="sections.gallery.photos.${i}.fy" value="${p.fy || 50}" style="width:100%;"></label>
          </div>
          <label style="font-size:0.68rem;color:#A1A1AA;display:block;margin-top:4px;">Crop Zoom (${p.zoom || 1}x)<input type="range" min="1" max="2.5" step="0.1" data-bind="sections.gallery.photos.${i}.zoom" value="${p.zoom || 1}" style="width:100%;"></label>
        </div>
      </div>`).join('');
      return `${fieldText('Gallery Heading', 'sections.gallery.title', s.title, 'Our Moments')}
        <div class="is-grid2">
          <div class="is-field"><label>Gallery Placement</label><select class="is-select-full" data-bind="sections.gallery.placement">
            <option value="top" ${(s.placement || 'top') === 'top' ? 'selected' : ''}>Top of card</option>
            <option value="middle" ${s.placement === 'middle' ? 'selected' : ''}>Middle of card</option>
            <option value="bottom" ${s.placement === 'bottom' ? 'selected' : ''}>Bottom of card</option>
          </select></div>
          <div class="is-field"><label>Gallery Layout</label><select class="is-select-full" data-bind="sections.gallery.layout">
            ${layouts.map(([v, l]) => `<option value="${v}" ${s.layout === v ? 'selected' : ''}>${l}</option>`).join('')}
          </select></div>
        </div>
        <div class="is-dropzone" id="isGalleryDrop">
          <div>Drop photos here or <strong>click to upload</strong> (JPG, PNG, WEBP)</div>
          <input type="file" id="isGalleryFile" accept="image/*" multiple style="display:none;">
          <input type="file" id="isGalleryReplaceFile" accept="image/*" style="display:none;">
        </div>
        <div class="is-photo-list">${photos}</div>`;
    }

    if (key === 'qrpass') {
      const activeGuest = guests.find((g) => g.qr_token === activeGuestToken) || null;
      return `<div class="is-grid2">
          ${fieldText('QR Section Heading', 'sections.qrpass.title', s.title, 'Entry QR Pass')}
          <div class="is-field"><label>QR Size (${s.size || 164}px)</label><input type="range" min="110" max="220" step="4" data-bind="sections.qrpass.size" value="${s.size || 164}" style="width:100%;"></div>
        </div>
        ${fieldText('Scanner Instruction', 'sections.qrpass.subtitle', s.subtitle, 'Present this QR code at the venue entrance for instant check-in')}
        <div class="is-field"><label>QR Color</label><div style="display:flex;gap:6px;align-items:center;">
          <input type="color" data-bind="sections.qrpass.darkColor" value="${esc(s.darkColor || '#09090B')}" style="width:40px;height:32px;border:none;background:none;cursor:pointer;">
          <button type="button" class="is-btn is-btn-sm" id="isResetQrColor">Use Template Ink</button>
        </div></div>
        <div class="is-chip-row">
          <label class="is-chip"><input type="checkbox" data-bind-chk="sections.qrpass.showGuestName" ${s.showGuestName !== false ? 'checked' : ''}> Guest name</label>
          <label class="is-chip"><input type="checkbox" data-bind-chk="sections.qrpass.showCategory" ${s.showCategory !== false ? 'checked' : ''}> Access category badge</label>
          <label class="is-chip"><input type="checkbox" data-bind-chk="sections.qrpass.showRef" ${s.showRef !== false ? 'checked' : ''}> Reference code</label>
        </div>
        <div class="is-subcard" style="font-size:0.76rem;color:#A1A1AA;">
          <strong style="color:#34D399;">✓ Live Gate Scanner Compatible</strong><br>
          ${activeGuest ? `Encoding unique token for <strong style="color:#F4F4F5;">${esc(activeGuest.full_name)}</strong> (${esc(activeGuest.reference_code || activeGuest.qr_token)})` : 'Select a guest in the top bar to preview their unique scannable QR code.'}
        </div>`;
    }

    if (key === 'dresscode') {
      const swatches = (s.colors || []).map((c, i) => `<span style="display:inline-flex;align-items:center;gap:4px;background:#1A1A22;padding:3px 6px;border-radius:8px;">
        <input type="color" data-bind="sections.dresscode.colors.${i}" value="${esc(c)}" style="width:26px;height:24px;border:none;background:none;">
        <button type="button" class="is-icon-btn" data-arr="dresscode.colors" data-idx="${i}" data-act="del">✕</button>
      </span>`).join('');
      const imgs = (s.images || []).map((u, i) => `<div style="position:relative;width:68px;height:86px;border-radius:6px;overflow:hidden;">
        <img src="${esc(u)}" style="width:100%;height:100%;object-fit:cover;">
        <button type="button" class="is-icon-btn" style="position:absolute;top:2px;right:2px;" data-arr="dresscode.images" data-idx="${i}" data-act="del">✕</button>
      </div>`).join('');
      return `<div class="is-grid2">
          ${fieldText('Title', 'sections.dresscode.title', s.title, 'Dress Code')}
          ${fieldText('Style', 'sections.dresscode.styleLabel', s.styleLabel, 'Black Tie / Formal / Traditional')}
        </div>
        ${fieldArea('Description', 'sections.dresscode.description', s.description, 'Attire guidance…')}
        ${fieldArea('Examples', 'sections.dresscode.examples', s.examples, 'Floor-length gowns, tailored suits…')}
        <div class="is-field"><label>Color Theme Swatches</label><div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;">${swatches}<button type="button" class="is-btn is-btn-sm" data-add="dc_color">+ Color</button></div></div>
        <div class="is-field"><label>Optional Attire Images</label><div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">${imgs}<button type="button" class="is-btn is-btn-sm" id="isDcImgBtn">+ Upload Image</button><input type="file" id="isDcImgFile" accept="image/*" style="display:none;"></div></div>`;
    }

    if (key === 'schedule') {
      const rows = (s.items || []).map((it, i) => `<div class="is-subcard">
        <div class="is-subcard-head"><span>Item #${i + 1}</span>
          <div><button type="button" class="is-icon-btn" data-arr="schedule.items" data-idx="${i}" data-act="up">↑</button>
          <button type="button" class="is-icon-btn" data-arr="schedule.items" data-idx="${i}" data-act="down">↓</button>
          <button type="button" class="is-icon-btn" data-arr="schedule.items" data-idx="${i}" data-act="del">✕</button></div>
        </div>
        <div class="is-grid2">
          ${fieldText('Event Name', `sections.schedule.items.${i}.name`, it.name, 'Welcome Cocktail')}
          <div class="is-field"><label>Time</label><input class="is-input" type="time" data-bind="sections.schedule.items.${i}.time" value="${esc(it.time || '')}"></div>
        </div>
        ${fieldText('Location', `sections.schedule.items.${i}.location`, it.location, 'Garden Terrace')}
        ${fieldArea('Description', `sections.schedule.items.${i}.description`, it.description, 'Brief details')}
      </div>`).join('');
      return `${fieldText('Schedule Heading', 'sections.schedule.title', s.title, 'Programme')}${rows}
        <button type="button" class="is-btn is-btn-sm" style="margin-top:10px;" data-add="schedule">+ Add Schedule Item</button>`;
    }

    if (key === 'guestbook') {
      const modRows = guestbookRows.length ? guestbookRows.map((m) => `<div class="is-subcard">
        <div class="is-subcard-head"><span>${esc(m.author_name)} <small style="color:#A1A1AA;">(${esc(m.status)})</small></span>
          <div style="display:flex;gap:4px;">
            ${m.status !== 'approved' ? `<button type="button" class="is-btn is-btn-sm" data-gb-mod="${m.id}" data-gb-st="approved">Approve</button>` : ''}
            ${m.status !== 'hidden' ? `<button type="button" class="is-btn is-btn-sm" data-gb-mod="${m.id}" data-gb-st="hidden">Hide</button>` : ''}
            <button type="button" class="is-btn is-btn-sm is-btn-danger" data-gb-mod="${m.id}" data-gb-st="delete">Del</button>
          </div>
        </div>
        <div style="font-size:0.78rem;color:#D4D4D8;">${esc(m.message)}</div>
      </div>`).join('') : '<p style="font-size:0.76rem;color:#71717A;margin-top:8px;">No guestbook messages received yet for this event.</p>';
      return `${fieldText('Guestbook Heading', 'sections.guestbook.title', s.title, 'Guestbook')}
        ${fieldArea('Prompt Message', 'sections.guestbook.prompt', s.prompt, 'Leave a few words of love…')}
        <div class="is-chip-row">
          <label class="is-chip"><input type="checkbox" data-bind-chk="sections.guestbook.moderation" ${s.moderation !== false ? 'checked' : ''}> Require host approval</label>
          <label class="is-chip"><input type="checkbox" data-bind-chk="sections.guestbook.askAttendance" ${s.askAttendance ? 'checked' : ''}> Include attendance dropdown</label>
        </div>
        <div class="is-field"><label>Moderation Queue (${guestbookRows.length})</label>${modRows}</div>`;
    }

    if (key === 'gifts') {
      return `${fieldText('Section Heading', 'sections.gifts.title', s.title, 'Gifts')}
        ${fieldArea('Gift Message', 'sections.gifts.message', s.message, 'Your presence is our greatest gift…')}
        <div class="is-grid2">
          ${fieldText('Registry Info', 'sections.gifts.registryText', s.registryText, 'Store or registry note')}
          ${fieldText('Registry URL', 'sections.gifts.registryUrl', s.registryUrl, 'https://…')}
        </div>
        <div class="is-subcard">
          <label class="is-chip"><input type="checkbox" data-bind-chk="sections.gifts.mobileEnabled" ${s.mobileEnabled ? 'checked' : ''}> Enable Mobile Money details</label>
          ${s.mobileEnabled ? `<div class="is-grid2">${fieldText('Provider', 'sections.gifts.mobileProvider', s.mobileProvider, 'M-Pesa / Tigo Pesa')}${fieldText('Number', 'sections.gifts.mobileNumber', s.mobileNumber, '+255 …')}</div>${fieldText('Account Name', 'sections.gifts.mobileName', s.mobileName, 'Registered name')}` : ''}
        </div>
        <div class="is-subcard">
          <label class="is-chip"><input type="checkbox" data-bind-chk="sections.gifts.bankEnabled" ${s.bankEnabled ? 'checked' : ''}> Enable Bank Transfer details</label>
          ${s.bankEnabled ? `<div class="is-grid2">${fieldText('Bank Name', 'sections.gifts.bankName', s.bankName, 'CRDB / NMB')}${fieldText('Account Number', 'sections.gifts.bankAccountNumber', s.bankAccountNumber, '015…')}</div><div class="is-grid2">${fieldText('Account Name', 'sections.gifts.bankAccountName', s.bankAccountName, 'Account holder')}${fieldText('Branch', 'sections.gifts.bankBranch', s.bankBranch, 'Optional branch')}</div>` : ''}
        </div>
        ${fieldArea('Custom Gift Instructions', 'sections.gifts.instructions', s.instructions, 'Optional instructions')}`;
    }

    if (key === 'thanks') {
      return `${fieldText('Heading', 'sections.thanks.heading', s.heading, 'Thank You')}
        <div class="is-field"><label>Message (Rich Text)</label>
          <div class="is-rt-bar">
            <button type="button" class="is-btn is-btn-sm" data-rt="bold" data-rt-target="thanks_rt"><b>B</b></button>
            <button type="button" class="is-btn is-btn-sm" data-rt="italic" data-rt-target="thanks_rt"><i>I</i></button>
            <button type="button" class="is-btn is-btn-sm" data-rt="underline" data-rt-target="thanks_rt"><u>U</u></button>
          </div>
          <div id="thanks_rt" class="is-rt-area" contenteditable="true" data-rt-bind="sections.thanks.html">${E.sanitizeHtml(s.html || '')}</div>
        </div>
        <div class="is-field"><label>Optional Image</label>
          ${s.image ? `<img src="${esc(s.image)}" style="max-height:110px;border-radius:8px;margin-bottom:6px;">` : ''}
          <div style="display:flex;gap:6px;">
            <button type="button" class="is-btn is-btn-sm" id="isThanksImgBtn">${s.image ? 'Replace Image' : 'Upload Image'}</button>
            ${s.image ? '<button type="button" class="is-btn is-btn-sm is-btn-danger" id="isThanksImgDel">Remove</button>' : ''}
            <input type="file" id="isThanksImgFile" accept="image/*" style="display:none;">
          </div>
        </div>`;
    }

    if (key === 'music') {
      return `<div class="is-field"><label>Audio Track (MP3, OGG, M4A, WAV)</label>
          ${s.url ? `<audio controls src="${esc(s.url)}" style="width:100%;margin-bottom:8px;"></audio>` : '<p style="font-size:0.78rem;color:#71717A;margin:4px 0 8px;">No music uploaded yet.</p>'}
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <button type="button" class="is-btn is-btn-sm is-btn-accent" id="isAudioBtn">${s.url ? 'Replace Audio' : 'Upload Audio'}</button>
            ${s.url ? '<button type="button" class="is-btn is-btn-sm is-btn-danger" id="isAudioDel">Remove</button>' : ''}
            <input type="file" id="isAudioFile" accept="audio/*" style="display:none;">
          </div>
        </div>
        <div class="is-field"><label>Default Volume (${Math.round((s.volume || 0.6) * 100)}%)</label>
          <input type="range" min="0.1" max="1" step="0.05" data-bind="sections.music.volume" value="${s.volume || 0.6}" style="width:100%;">
        </div>
        <label class="is-chip" style="margin-top:8px;"><input type="checkbox" data-bind-chk="sections.music.autoplay" ${s.autoplay ? 'checked' : ''}> Attempt autoplay when browser permits (or on envelope open)</label>`;
    }

    if (key === 'envelope') {
      return `<div class="is-grid2">
          <div class="is-field"><label>Envelope Style</label><select class="is-select-full" data-bind="sections.envelope.style">
            ${[['classic', 'Classic'], ['pocket', 'Pocket'], ['modern', 'Modern']].map(([v, l]) => `<option value="${v}" ${s.style === v ? 'selected' : ''}>${l}</option>`).join('')}
          </select></div>
          ${fieldText('Wax Seal Text (1–3 chars)', 'sections.envelope.sealText', s.sealText, 'e.g. A&Z')}
        </div>
        <div class="is-grid2" style="margin-top:8px;">
          <div class="is-field"><label>Envelope Color</label><input type="color" data-bind="sections.envelope.color" value="${esc(s.color || '#E9DCC9')}" style="width:100%;height:34px;border:none;background:none;"></div>
          <div class="is-field"><label>Liner & Seal Color</label><input type="color" data-bind="sections.envelope.liner" value="${esc(s.liner || '#B8955A')}" style="width:100%;height:34px;border:none;background:none;"></div>
        </div>
        <div class="is-field"><label>Backdrop Color</label><input type="color" data-bind="sections.envelope.background" value="${esc(s.background || '#2B2420')}" style="width:100%;height:34px;border:none;background:none;"></div>
        <button type="button" class="is-btn is-btn-sm" style="margin-top:10px;" id="isTestEnvelopeBtn">Preview Envelope Animation</button>`;
    }

    if (key === 'share') {
      const baseUrl = siteMeta && siteMeta.public_url ? siteMeta.public_url : 'Publish invitation to generate link';
      const guestUrl = (siteMeta && siteMeta.public_url && activeGuestToken)
        ? `${siteMeta.public_url}&g=${encodeURIComponent(activeGuestToken)}`
        : baseUrl;
      const waHref = (siteMeta && siteMeta.public_url)
        ? `https://wa.me/?text=${encodeURIComponent((s.message || '') + ' ' + guestUrl)}`
        : '#';
      return `${fieldArea('Share Message', 'sections.share.message', s.message, 'You are warmly invited!')}
        <div class="is-field"><label>Invitation Link ${activeGuestToken ? '(Guest-specific)' : '(General)'}</label>
          <div style="display:flex;gap:6px;">
            <input class="is-input" type="text" readonly id="isShareUrlInput" value="${esc(guestUrl)}">
            <button type="button" class="is-btn is-btn-sm" id="isCopyShareBtn">Copy</button>
          </div>
        </div>
        <div style="display:flex;gap:8px;margin-top:10px;flex-wrap:wrap;">
          <a class="is-btn is-btn-sm" style="background:#16A34A;border-color:#16A34A;" href="${esc(waHref)}" target="_blank" rel="noopener">Share on WhatsApp</a>
          ${siteMeta && siteMeta.status === 'published' ? `<a class="is-btn is-btn-sm" href="${esc(guestUrl)}" target="_blank" rel="noopener">Open Published Page</a>` : '<span style="font-size:0.74rem;color:#A1A1AA;align-self:center;">Click Publish to activate link.</span>'}
        </div>`;
    }
    return '';
  }

  function renderCards() {
    const pane = $('isEditorPane');
    if (!pane) return;
    const flowCards = content.order
      .filter((k) => k !== 'guestbook')
      .map((k) => cardShell(k, buildCardBody(k), { noToggle: k === 'basic' }))
      .join('');
    const utilCards = ['music', 'envelope'].map((k) => cardShell(k, buildCardBody(k))).join('');
    pane.innerHTML = renderStyleCard() + flowCards + utilCards;
    wireCardUploads();
  }

  function renderUploadCardPanel() {
    const pane = $('isEditorPane');
    if (!pane) return;
    if (!content.customCard) content.customCard = E.defaultContent(content.eventType).customCard;
    const uc = content.customCard;
    const activeGuest = guests.find((g) => g.qr_token === activeGuestToken) || null;
    const styles = [['glass', 'Glass White'], ['white', 'Solid White'], ['dark', 'Dark Luxury'], ['transparent', 'Transparent']];
    pane.innerHTML = `<div class="is-card is-open" style="border-color:#E11D74;">
      <div class="is-card-head" style="cursor:default;">
        <div class="is-card-title"><span class="is-card-ico">📤</span><span>Upload Custom Card &amp; QR Pass</span></div>
      </div>
      <div class="is-card-body" style="display:block;">
        <p style="font-size:0.78rem;color:#A1A1AA;margin:6px 0 10px;">Upload your designed invitation card for <strong style="color:#F4F4F5;">${esc(currentEvent ? currentEvent.title : 'this event')}</strong>. Each guest's name and unique scannable QR code will be automatically added on their Digital Pass.</p>
        <div class="is-dropzone" id="isCustomCardDrop">
          <div>${uc.imageUrl ? '✓ Card uploaded — <strong>click or drop to replace</strong>' : 'Drop invitation card image here or <strong>click to upload</strong> (JPG, PNG, WEBP)'}</div>
          <input type="file" id="isCustomCardFile" accept="image/*" style="display:none;">
        </div>
        ${uc.imageUrl ? `<div style="margin-top:8px;display:flex;gap:8px;"><button type="button" class="is-btn is-btn-sm is-btn-danger" id="isCustomCardDel">Remove Uploaded Card</button></div>` : ''}
        <div class="is-grid2" style="margin-top:12px;">
          <div class="is-field"><label>Horizontal Position X (${uc.x || 50}%)</label><input type="range" min="10" max="90" data-bind="customCard.x" value="${uc.x || 50}" style="width:100%;"></div>
          <div class="is-field"><label>Vertical Position Y (${uc.y || 78}%)</label><input type="range" min="10" max="90" data-bind="customCard.y" value="${uc.y || 78}" style="width:100%;"></div>
        </div>
        <div class="is-grid2">
          <div class="is-field"><label>QR Code Size (${uc.qrSize || 124}px)</label><input type="range" min="76" max="200" step="4" data-bind="customCard.qrSize" value="${uc.qrSize || 124}" style="width:100%;"></div>
          <div class="is-field"><label>QR &amp; Guest Box Style</label><select class="is-select-full" data-bind="customCard.badgeStyle">
            ${styles.map(([v, l]) => `<option value="${v}" ${(uc.badgeStyle || 'glass') === v ? 'selected' : ''}>${l}</option>`).join('')}
          </select></div>
        </div>
        <div class="is-grid2">
          <div class="is-field"><label>Guest Name Color</label><input type="color" data-bind="customCard.textColor" value="${esc(uc.textColor || '#111827')}" style="width:100%;height:34px;border:none;background:none;"></div>
          <div class="is-field"><label>QR Code Color</label><input type="color" data-bind="customCard.qrColor" value="${esc(uc.qrColor || '#09090B')}" style="width:100%;height:34px;border:none;background:none;"></div>
        </div>
        <div class="is-chip-row" style="margin-top:10px;">
          <label class="is-chip"><input type="checkbox" data-bind-chk="customCard.showName" ${uc.showName !== false ? 'checked' : ''}> Show guest name</label>
          <label class="is-chip"><input type="checkbox" data-bind-chk="customCard.showCategory" ${uc.showCategory !== false ? 'checked' : ''}> Show category badge</label>
          <label class="is-chip"><input type="checkbox" data-bind-chk="customCard.showRef" ${uc.showRef !== false ? 'checked' : ''}> Show reference code</label>
        </div>
        <div class="is-subcard" style="font-size:0.76rem;color:#A1A1AA;margin-top:12px;">
          <strong style="color:#34D399;">✓ Auto-Personalization Active</strong><br>
          ${activeGuest ? `Previewing <strong style="color:#F4F4F5;">${esc(activeGuest.full_name)}</strong> (${esc(activeGuest.reference_code || activeGuest.qr_token)}). Click <strong>Save for Digital Pass</strong> to apply to all guests of this event.` : 'Upload your card and click <strong>Save for Digital Pass</strong>.'}
        </div>
      </div>
    </div>`;

    const drop = $('isCustomCardDrop'), fileInp = $('isCustomCardFile'), delBtn = $('isCustomCardDel');
    const doUpload = async (f) => {
      if (!f) return;
      try {
        toast('Uploading invitation card…', 'info');
        const url = await uploadFile(f, 'image');
        content.customCard.imageUrl = url;
        content.customCard.enabled = true;
        renderUploadCardPanel();
        schedulePreview();
        toast('Card uploaded! Adjust QR & guest name position, then click Save for Digital Pass.', 'success');
      } catch (err) { toast(err.message, 'error'); }
    };
    if (drop && fileInp) {
      drop.onclick = () => fileInp.click();
      fileInp.onchange = () => { doUpload(fileInp.files && fileInp.files[0]); fileInp.value = ''; };
      drop.ondragover = (e) => { e.preventDefault(); drop.classList.add('is-over'); };
      drop.ondragleave = () => drop.classList.remove('is-over');
      drop.ondrop = (e) => { e.preventDefault(); drop.classList.remove('is-over'); doUpload(e.dataTransfer.files && e.dataTransfer.files[0]); };
    }
    if (delBtn) delBtn.onclick = () => { content.customCard.imageUrl = ''; renderUploadCardPanel(); schedulePreview(); };
  }

  // ------------------------------------------------------------------
  // Data Binding & Array Helpers
  // ------------------------------------------------------------------
  function setByPath(obj, path, val) {
    const parts = path.split('.');
    let cur = obj;
    for (let i = 0; i < parts.length - 1; i++) {
      const k = /^\d+$/.test(parts[i]) ? +parts[i] : parts[i];
      if (cur[k] == null) cur[k] = {};
      cur = cur[k];
    }
    const last = parts[parts.length - 1];
    cur[/^\d+$/.test(last) ? +last : last] = val;
  }

  function handleAdd(kind, preset) {
    const s = content.sections;
    if (kind === 'family') s.family.groups.push({ label: preset || 'Family', names: '', guardians: '', message: '' });
    else if (kind === 'announcement') s.announcement.blocks.push({ html: 'Your custom announcement…', align: 'center', size: 16, color: '' });
    else if (kind === 'ceremony') s.ceremony.items.push({ id: E.uid(), title: 'Ceremony', date: '', start: '', end: '', venue: '', address: '', mapUrl: '', description: '' });
    else if (kind === 'reception') s.reception.items.push({ id: E.uid(), title: 'Reception', date: '', start: '', end: '', venue: '', address: '', mapUrl: '', description: '' });
    else if (kind === 'dc_color') s.dresscode.colors.push('#B8955A');
    else if (kind === 'schedule') s.schedule.items.push({ id: E.uid(), name: '', time: '', description: '', location: '' });
    renderCards();
    schedulePreview();
  }

  function handleArrayAct(arrPath, idx, act) {
    const [secKey, prop] = arrPath.split('.');
    const arr = content.sections[secKey] && content.sections[secKey][prop];
    if (!Array.isArray(arr)) return;
    if (act === 'del') arr.splice(idx, 1);
    else if (act === 'up' && idx > 0) [arr[idx - 1], arr[idx]] = [arr[idx], arr[idx - 1]];
    else if (act === 'down' && idx < arr.length - 1) [arr[idx], arr[idx + 1]] = [arr[idx + 1], arr[idx]];
    renderCards();
    schedulePreview();
  }

  // ------------------------------------------------------------------
  // Uploads (Images up to 12 MB with automatic fallback optimization for strict shared hosts)
  // ------------------------------------------------------------------
  async function optimizeImageIfNeeded(file, maxDim = 2200, quality = 0.88) {
    return new Promise((resolve) => {
      const img = new Image();
      const objUrl = URL.createObjectURL(file);
      img.onload = () => {
        URL.revokeObjectURL(objUrl);
        let w = img.naturalWidth || img.width;
        let h = img.naturalHeight || img.height;
        if (w > maxDim || h > maxDim) {
          const scale = maxDim / Math.max(w, h);
          w = Math.round(w * scale);
          h = Math.round(h * scale);
        }
        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(img, 0, 0, w, h);
        canvas.toBlob((blob) => {
          if (!blob) { resolve(file); return; }
          const baseName = (file.name || 'photo').replace(/\.[^.]+$/, '') + '.jpg';
          resolve(new File([blob], baseName, { type: 'image/jpeg' }));
        }, 'image/jpeg', quality);
      };
      img.onerror = () => { URL.revokeObjectURL(objUrl); resolve(file); };
      img.src = objUrl;
    });
  }

  async function uploadFile(file, kind) {
    const maxBytes = kind === 'audio' ? 15 * 1024 * 1024 : 12 * 1024 * 1024;
    if (file.size > maxBytes) {
      throw new Error(kind === 'audio' ? 'Audio must be under 15 MB.' : 'Picture must be under 12 MB.');
    }

    async function sendBlob(blob) {
      const fd = new FormData();
      fd.append('event_id', String(eventId));
      fd.append('kind', kind);
      fd.append('csrf', csrf);
      fd.append('file', blob);
      const r = await fetch(`${API}?action=upload`, { method: 'POST', credentials: 'same-origin', body: fd });
      const text = await r.text();
      let d = null;
      try { d = JSON.parse(text); } catch (e) {}
      return { ok: r.ok, status: r.status, data: d };
    }

    let res = await sendBlob(file);
    // If shared hosting rejects a large 10MB image with 413/server cap, optimize and retry once cleanly
    if (!res.ok && kind === 'image' && (res.status === 413 || (res.data && res.data.code === 'FILE_TOO_LARGE') || !res.data)) {
      const optimized = await optimizeImageIfNeeded(file, 2000, 0.86);
      res = await sendBlob(optimized);
    }

    if (!res.ok || !res.data || !res.data.success) {
      throw new Error((res.data && res.data.error) || `Upload failed (HTTP ${res.status})`);
    }
    return res.data.url;
  }

  let replacePhotoIdx = -1;
  function wireCardUploads() {
    const drop = $('isGalleryDrop'), gFile = $('isGalleryFile'), repFile = $('isGalleryReplaceFile');
    const doGalleryFiles = async (files) => {
      for (const f of Array.from(files || [])) {
        try {
          toast(`Uploading ${f.name}…`, 'info');
          const url = await uploadFile(f, 'image');
          content.sections.gallery.photos.push({ url, fx: 50, fy: 50, zoom: 1, caption: '' });
          content.sections.gallery.enabled = true;
          renderCards();
          schedulePreview();
          toast('Photo uploaded', 'success');
        } catch (err) { toast(err.message, 'error'); }
      }
    };
    if (drop && gFile) {
      drop.onclick = () => gFile.click();
      gFile.onchange = () => { doGalleryFiles(gFile.files); gFile.value = ''; };
      drop.ondragover = (e) => { e.preventDefault(); drop.classList.add('is-over'); };
      drop.ondragleave = () => drop.classList.remove('is-over');
      drop.ondrop = (e) => { e.preventDefault(); drop.classList.remove('is-over'); doGalleryFiles(e.dataTransfer.files); };
    }
    if (repFile) {
      repFile.onchange = async () => {
        const f = repFile.files && repFile.files[0];
        if (!f || replacePhotoIdx < 0) return;
        try {
          const url = await uploadFile(f, 'image');
          content.sections.gallery.photos[replacePhotoIdx].url = url;
          renderCards();
          schedulePreview();
          toast('Photo replaced', 'success');
        } catch (err) { toast(err.message, 'error'); }
        replacePhotoIdx = -1; repFile.value = '';
      };
    }

    const dcBtn = $('isDcImgBtn'), dcFile = $('isDcImgFile');
    if (dcBtn && dcFile) {
      dcBtn.onclick = () => dcFile.click();
      dcFile.onchange = async () => {
        const f = dcFile.files && dcFile.files[0]; if (!f) return;
        try {
          const url = await uploadFile(f, 'image');
          content.sections.dresscode.images.push(url);
          renderCards(); schedulePreview(); toast('Dress code image uploaded', 'success');
        } catch (err) { toast(err.message, 'error'); }
      };
    }

    const thBtn = $('isThanksImgBtn'), thFile = $('isThanksImgFile'), thDel = $('isThanksImgDel');
    if (thBtn && thFile) {
      thBtn.onclick = () => thFile.click();
      thFile.onchange = async () => {
        const f = thFile.files && thFile.files[0]; if (!f) return;
        try {
          content.sections.thanks.image = await uploadFile(f, 'image');
          renderCards(); schedulePreview(); toast('Image uploaded', 'success');
        } catch (err) { toast(err.message, 'error'); }
      };
    }
    if (thDel) thDel.onclick = () => { content.sections.thanks.image = ''; renderCards(); schedulePreview(); };

    const aBtn = $('isAudioBtn'), aFile = $('isAudioFile'), aDel = $('isAudioDel');
    if (aBtn && aFile) {
      aBtn.onclick = () => aFile.click();
      aFile.onchange = async () => {
        const f = aFile.files && aFile.files[0]; if (!f) return;
        try {
          toast('Uploading audio…', 'info');
          content.sections.music.url = await uploadFile(f, 'audio');
          content.sections.music.enabled = true;
          renderCards(); schedulePreview(); toast('Audio uploaded', 'success');
        } catch (err) { toast(err.message, 'error'); }
      };
    }
    if (aDel) aDel.onclick = () => { content.sections.music.url = ''; renderCards(); schedulePreview(); };

    const envBtn = $('isTestEnvelopeBtn');
    if (envBtn) envBtn.onclick = () => openTemplatePreview(templateId, true);

    const copyBtn = $('isCopyShareBtn');
    if (copyBtn) copyBtn.onclick = () => {
      const inp = $('isShareUrlInput');
      if (!inp) return;
      navigator.clipboard ? navigator.clipboard.writeText(inp.value).then(() => toast('Link copied', 'success')) : (inp.select(), document.execCommand('copy'), toast('Link copied', 'success'));
    };

    const acc = $('isAccentColor'), rst = $('isResetAccent'), fp = $('isFontPairSelect'), qrRst = $('isResetQrColor'), cardLang = $('isCardLangSelect');
    if (acc) acc.oninput = () => { content.style.accent = acc.value; schedulePreview(); };
    if (rst) rst.onclick = () => { content.style.accent = ''; renderCards(); schedulePreview(); };
    if (fp) fp.onchange = () => { content.style.fontPair = fp.value; schedulePreview(); };
    if (qrRst) qrRst.onclick = () => { content.sections.qrpass.darkColor = ''; renderCards(); schedulePreview(); };
    if (cardLang) cardLang.onchange = () => setCardLanguage(cardLang.value);
  }

  // ------------------------------------------------------------------
  // Save & Publish
  // ------------------------------------------------------------------
  async function saveOrPublish() {
    const targetEventId = Number(eventId);
    if (!targetEventId) {
      toast('Select an event before saving.', 'error');
      return false;
    }
    const payloadContent = JSON.parse(JSON.stringify(content));
    const btn = $('isSaveBtn');
    if (btn) btn.disabled = true;
    setSaveStatus('saving', 'Saving…');
    try {
      const r = await fetch(`${API}?action=save`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ event_id: targetEventId, template_id: templateId, content: payloadContent })
      });
      const d = await r.json();
      if (!r.ok || !d.success) throw new Error(d.error || 'Save failed');
      if (targetEventId !== eventId) return true; // User switched events mid-save
      siteMeta = Object.assign(siteMeta || {}, {
        template_id: templateId,
        slug: d.slug, status: d.status, version: d.version,
        public_url: d.public_url, published_at: d.published_at
      });
      const tName = (E.TEMPLATE_MAP[templateId] || {}).name || templateId;
      setSaveStatus('saved', `Saved · ${content.customCard && content.customCard.enabled ? 'Uploaded Card' : tName}`);
      syncTopbar();
      toast(`Saved "${content.customCard && content.customCard.enabled ? 'Uploaded Card' : tName}" for Digital Passes!`, 'success');
      return true;
    } catch (err) {
      setSaveStatus('error', 'Save failed');
      toast(err.message || 'Could not save invitation.', 'error');
      return false;
    } finally {
      if (btn) btn.disabled = false;
    }
  }

  function setCardLanguage(nextLang) {
    const lang = nextLang === 'sw' ? 'sw' : 'en';
    E.applyLanguage(content, lang);
    const topSel = $('isLangSelect');
    if (topSel) topSel.value = lang;
    const cardSel = $('isCardLangSelect');
    if (cardSel) cardSel.value = lang;
    setSaveStatus('', 'Unsaved changes');
    if (view === 'gallery') {
      renderGalleryCards();
    } else if (view === 'editor') {
      renderCards();
      renderLivePreview();
    } else {
      renderLivePreview();
    }
  }

  // ------------------------------------------------------------------
  // Global Event Delegation
  // ------------------------------------------------------------------
  function init() {
    // Topbar
    const evSel = $('isEventSelect');
    if (evSel) evSel.addEventListener('change', () => { userPickedTemplate = false; loadEvent(evSel.value); });
    const gSel = $('isGuestSelect');
    if (gSel) gSel.addEventListener('change', () => {
      activeGuestToken = gSel.value;
      renderLivePreview();
      if (openCards.share) renderCards();
    });
    const lSel = $('isLangSelect');
    if (lSel) lSel.addEventListener('change', () => setCardLanguage(lSel.value));
    if ($('isBtnViewGallery')) $('isBtnViewGallery').onclick = () => switchView('gallery');
    if ($('isBtnViewEditor')) $('isBtnViewEditor').onclick = () => switchView('editor');
    if ($('isBtnViewUpload')) $('isBtnViewUpload').onclick = () => switchView('upload');
    if ($('isSaveBtn')) $('isSaveBtn').onclick = () => saveOrPublish(true);

    // Gallery search
    const srch = $('isTplSearch');
    if (srch) srch.addEventListener('input', () => { filterSearch = srch.value; renderGalleryCards(); });

    // Preview modal
    if ($('isPreviewModalClose')) $('isPreviewModalClose').onclick = () => {
      const body = $('isPreviewModalBody');
      if (body && body._ieCleanup) body._ieCleanup();
      $('isPreviewModal').classList.remove('is-open');
    };
    if ($('isPreviewModalUse')) $('isPreviewModalUse').onclick = () => {
      const tid = $('isPreviewModalUse').dataset.tid;
      $('isPreviewModal').classList.remove('is-open');
      if (tid) selectTemplate(tid);
    };

    // Editor pane delegation
    const pane = $('isEditorPane');
    if (pane) {
      pane.addEventListener('click', async (e) => {
        const mv = e.target.closest('[data-move]');
        if (mv) {
          e.stopPropagation();
          const k = mv.dataset.move, dir = +mv.dataset.dir, i = content.order.indexOf(k);
          if (i >= 0 && i + dir >= 0 && i + dir < content.order.length) {
            [content.order[i], content.order[i + dir]] = [content.order[i + dir], content.order[i]];
            renderCards(); schedulePreview();
          }
          return;
        }
        if (e.target.closest('.is-switch')) return;
        const acc = e.target.closest('[data-acc]');
        if (acc) {
          const k = acc.dataset.acc;
          openCards[k] = !openCards[k];
          renderCards();
          return;
        }
        const add = e.target.closest('[data-add]');
        if (add) { handleAdd(add.dataset.add, add.dataset.preset); return; }
        const arr = e.target.closest('[data-arr]');
        if (arr) { handleArrayAct(arr.dataset.arr, +arr.dataset.idx, arr.dataset.act); return; }
        const rep = e.target.closest('[data-replace-photo]');
        if (rep) { replacePhotoIdx = +rep.dataset.replacePhoto; const f = $('isGalleryReplaceFile'); if (f) f.click(); return; }
        const rt = e.target.closest('[data-rt]');
        if (rt) {
          const area = $(rt.dataset.rtTarget);
          if (area) {
            area.focus();
            if (rt.dataset.rt === 'link') {
              const url = window.prompt('Enter link URL (https://...):', 'https://');
              if (url && /^https?:\/\//i.test(url)) document.execCommand('createLink', false, url);
            } else {
              document.execCommand(rt.dataset.rt, false, null);
            }
            setByPath(content, area.dataset.rtBind, area.innerHTML);
            schedulePreview();
          }
          return;
        }
        const gb = e.target.closest('[data-gb-mod]');
        if (gb) {
          try {
            const r = await fetch(`${API}?action=guestbook_moderate`, {
              method: 'POST', credentials: 'same-origin',
              headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
              body: JSON.stringify({ event_id: eventId, id: +gb.dataset.gbMod, status: gb.dataset.gbSt })
            });
            const d = await r.json();
            if (d.success) {
              if (gb.dataset.gbSt === 'delete') guestbookRows = guestbookRows.filter((x) => x.id !== +gb.dataset.gbMod);
              else guestbookRows.forEach((x) => { if (x.id === +gb.dataset.gbMod) x.status = gb.dataset.gbSt; });
              renderCards(); toast('Guestbook updated', 'success');
            }
          } catch (err) { toast('Moderation failed', 'error'); }
        }
      });

      pane.addEventListener('input', (e) => {
        const b = e.target.closest('[data-bind]');
        if (b) {
          setByPath(content, b.dataset.bind, b.type === 'range' || b.type === 'number' ? Number(b.value) : b.value);
          schedulePreview();
          return;
        }
        const rt = e.target.closest('[data-rt-bind]');
        if (rt) { setByPath(content, rt.dataset.rtBind, rt.innerHTML); schedulePreview(); }
      });

      pane.addEventListener('change', (e) => {
        const tg = e.target.closest('[data-toggle-sec]');
        if (tg) {
          content.sections[tg.dataset.toggleSec].enabled = tg.checked;
          if (tg.checked) openCards[tg.dataset.toggleSec] = true;
          renderCards(); schedulePreview(); return;
        }
        const bs = e.target.closest('[data-basic-show]');
        if (bs) { content.sections.basic.show[bs.dataset.basicShow] = bs.checked; schedulePreview(); return; }
        const bc = e.target.closest('[data-bind-chk]');
        if (bc) {
          setByPath(content, bc.dataset.bindChk, bc.checked);
          if (view === 'upload') renderUploadCardPanel();
          else renderCards();
          schedulePreview();
          return;
        }
        const b = e.target.closest('[data-bind]');
        if (b && b.tagName === 'SELECT') {
          setByPath(content, b.dataset.bind, b.value);
          if (b.dataset.bind.includes('.type')) renderCards();
          schedulePreview();
        }
      });
    }

    // Bottom bar controls
    const shell = $('isShell');
    document.querySelectorAll('[data-edit-mode]').forEach((btn) => {
      btn.addEventListener('click', () => {
        editMode = btn.dataset.editMode;
        shell.classList.remove('mode-split', 'mode-edit', 'mode-preview');
        shell.classList.add('mode-' + editMode);
        document.querySelectorAll('[data-edit-mode]').forEach((x) => x.classList.toggle('is-active', x === btn));
        if (editMode !== 'edit') renderLivePreview();
      });
    });
    const zRange = $('isZoomRange');
    if (zRange) zRange.addEventListener('input', () => {
      zoom = Number(zRange.value);
      $('isZoomVal').textContent = zoom + '%';
      const st = $('isPreviewStage');
      if (st) st.style.transform = `scale(${zoom / 100})`;
    });
    if ($('isFullPreviewBtn')) $('isFullPreviewBtn').onclick = () => openTemplatePreview(templateId, true);

    // Expose helper for inline buttons & tests
    window.InviteStudio = {
      openGallery: () => switchView('gallery'),
      openUpload: () => switchView('upload'),
      previewTemplate: (tid) => openTemplatePreview(tid, false),
      selectTemplate,
      save: () => saveOrPublish(true)
    };

    switchView(view);
    loadEvent(eventId);
  }

  document.addEventListener('DOMContentLoaded', init);
})();
