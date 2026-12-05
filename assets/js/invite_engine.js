/**
 * LEULA EVENTS — INVITATION TEMPLATE ENGINE
 * ------------------------------------------
 * One renderer shared by: the template gallery thumbnails, the editor live preview,
 * the full-screen preview and the published invitation (invite.php).
 * Templates are structured configurations (layout + variant + palette + typography +
 * decoration + section styling). Content is template-independent JSON.
 * All artwork is original vector SVG generated here.
 */
(function (global) {
  'use strict';

  // ------------------------------------------------------------------
  // Utilities
  // ------------------------------------------------------------------
  const ESC = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ESC[c]);
  const nl2br = (s) => esc(s).replace(/\r?\n/g, '<br>');
  const has = (v) => v != null && String(v).trim() !== '';
  const hex = (c, fb) => (/^#[0-9a-f]{6}$/i.test(String(c || '')) ? String(c) : fb);
  const clamp = (n, a, b) => Math.min(b, Math.max(a, n));

  function safeLink(u) {
    u = String(u || '').trim();
    return /^https?:\/\//i.test(u) ? u : '';
  }
  function mediaSrc(u, base) {
    u = String(u || '');
    if (/^uploads\/invitations\/\d+\/[A-Za-z0-9_.\-]+$/.test(u)) return (base || '') + u;
    if (/^data:image\/svg\+xml[;,]/i.test(u)) return u;
    return '';
  }
  function cssUrl(u) {
    return String(u).replace(/'/g, '%27').replace(/\(/g, '%28').replace(/\)/g, '%29');
  }

  function seeded(seedStr) {
    let h = 1779033703 ^ String(seedStr).length;
    for (let i = 0; i < seedStr.length; i++) {
      h = Math.imul(h ^ seedStr.charCodeAt(i), 3432918353);
      h = (h << 13) | (h >>> 19);
    }
    return function () {
      h = Math.imul(h ^ (h >>> 16), 2246822507);
      h = Math.imul(h ^ (h >>> 13), 3266489909);
      h ^= h >>> 16;
      return (h >>> 0) / 4294967296;
    };
  }

  const MONTHS_EN = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  const DAYS_EN = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
  const MONTHS_SW = ['Januari', 'Februari', 'Machi', 'Aprili', 'Mei', 'Juni', 'Julai', 'Agosti', 'Septemba', 'Oktoba', 'Novemba', 'Desemba'];
  const DAYS_SW = ['Jumapili', 'Jumatatu', 'Jumanne', 'Jumatano', 'Alhamisi', 'Ijumaa', 'Jumamosi'];

  const I18N = {
    en: {
      dear: (name) => `Dear <strong>${esc(name)}</strong>, you are invited`,
      hostedBy: 'Hosted by',
      presentedBy: 'Presented by',
      date: 'Date',
      time: 'Time',
      venue: 'Venue',
      viewLocation: 'View location',
      theInvitation: 'The Invitation',
      reqMarriage: 'request the honour of your presence at the marriage of',
      reqGeneral: 'cordially invite you to',
      passSuffix: 'PASS',
      openInvitation: 'Open invitation',
      youAreInvited: 'You are invited',
      playMusic: 'Play music',
      pauseMusic: 'Pause music',
      guardians: 'Guardians',
      defaults: {
        weddingHeadline: 'Wedding Invitation',
        engagementHeadline: 'Engagement Celebration',
        generalHeadline: 'Official Invitation',
        familyTitle: 'Our Families',
        ceremonyTitle: 'Ceremony',
        eventDetailsTitle: 'Event Details',
        galleryTitle: 'Our Moments',
        receptionTitle: 'Reception',
        scheduleTitle: 'Programme',
        dresscodeTitle: 'Dress Code',
        qrpassTitle: 'Entry QR Pass',
        qrpassSubtitle: 'Present this QR code at the venue entrance for instant check-in',
        giftsTitle: 'Gifts',
        thanksHeading: 'Thank You',
        shareMessage: 'You are warmly invited!'
      }
    },
    sw: {
      dear: (name) => `Mpendwa <strong>${esc(name)}</strong>, umealikwa`,
      hostedBy: 'Mwenyeji:',
      presentedBy: 'Imeandaliwa na',
      date: 'Tarehe',
      time: 'Muda',
      venue: 'Ukumbi',
      viewLocation: 'Tazama ramani',
      theInvitation: 'Mwaliko Rasmi',
      reqMarriage: 'tunaomba heshima ya uwepo wako katika harusi ya',
      reqGeneral: 'tunakualika kwa heshima katika',
      passSuffix: 'PASI',
      openInvitation: 'Fungua mwaliko',
      youAreInvited: 'Umealikwa kwa heshima',
      playMusic: 'Cheza muziki',
      pauseMusic: 'Simamisha muziki',
      guardians: 'Walezi',
      defaults: {
        weddingHeadline: 'Mwaliko wa Harusi',
        engagementHeadline: 'Sherehe ya Uchumba',
        generalHeadline: 'Mwaliko Rasmi',
        familyTitle: 'Familia Zetu',
        ceremonyTitle: 'Ibada / Sherehe',
        eventDetailsTitle: 'Taarifa za Hafla',
        galleryTitle: 'Picha Zetu',
        receptionTitle: 'Hafla ya Jioni',
        scheduleTitle: 'Ratiba ya Hafla',
        dresscodeTitle: 'Mavazi Rasmi',
        qrpassTitle: 'Pasi ya QR ya Kuingia',
        qrpassSubtitle: 'Onyesha msimbo huu wa QR mlangoni ili kuingia ukumbini',
        giftsTitle: 'Zawadi',
        thanksHeading: 'Asante Sana',
        shareMessage: 'Umealikwa kwa heshima kubwa!'
      }
    }
  };
  function L(c) { return (c && c.lang === 'sw') ? I18N.sw : I18N.en; }

  function applyLanguage(c, nextLang) {
    if (!c || !c.sections) return c;
    const lang = nextLang === 'sw' ? 'sw' : 'en';
    const prevLang = c.lang === 'sw' ? 'sw' : 'en';
    c.lang = lang;
    const fromD = I18N[prevLang].defaults;
    const toD = I18N[lang].defaults;
    const enD = I18N.en.defaults;
    const swD = I18N.sw.defaults;

    const swap = (obj, prop, key) => {
      if (!obj) return;
      const cur = String(obj[prop] || '').trim();
      if (!cur || cur === fromD[key] || cur === enD[key] || cur === swD[key]) {
        obj[prop] = toD[key];
      }
    };

    const s = c.sections;
    const isCouple = COUPLE_TYPES.includes(c.eventType || 'wedding');
    if (s.basic) {
      const curH = String(s.basic.headline || '').trim();
      const headlineMap = [
        ['weddingHeadline', 'weddingHeadline'],
        ['engagementHeadline', 'engagementHeadline'],
        ['generalHeadline', 'generalHeadline']
      ];
      let matched = false;
      for (const [k] of headlineMap) {
        if (curH === enD[k] || curH === swD[k]) {
          s.basic.headline = toD[k];
          matched = true;
          break;
        }
      }
      if (!matched && !curH) {
        s.basic.headline = isCouple ? (c.eventType === 'engagement' ? toD.engagementHeadline : toD.weddingHeadline) : toD.generalHeadline;
      }
    }
    swap(s.family, 'title', 'familyTitle');
    swap(s.ceremony, 'title', isCouple ? 'ceremonyTitle' : 'eventDetailsTitle');
    swap(s.gallery, 'title', 'galleryTitle');
    swap(s.reception, 'title', 'receptionTitle');
    swap(s.schedule, 'title', 'scheduleTitle');
    swap(s.dresscode, 'title', 'dresscodeTitle');
    swap(s.qrpass, 'title', 'qrpassTitle');
    swap(s.qrpass, 'subtitle', 'qrpassSubtitle');
    swap(s.gifts, 'title', 'giftsTitle');
    swap(s.thanks, 'heading', 'thanksHeading');
    swap(s.share, 'message', 'shareMessage');
    return c;
  }

  function parseDate(d) {
    const m = String(d || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!m) return null;
    const dt = new Date(Date.UTC(+m[1], +m[2] - 1, +m[3]));
    return isNaN(dt.getTime()) ? null : dt;
  }
  function formatDate(d, style, lang) {
    const dt = parseDate(d);
    if (!dt) return has(d) ? String(d) : '';
    const months = lang === 'sw' ? MONTHS_SW : MONTHS_EN;
    const days = lang === 'sw' ? DAYS_SW : DAYS_EN;
    const day = dt.getUTCDate(), mon = dt.getUTCMonth(), yr = dt.getUTCFullYear();
    if (style === 'numeric') return `${String(day).padStart(2, '0')} · ${String(mon + 1).padStart(2, '0')} · ${yr}`;
    if (style === 'short') return `${day} ${months[mon].slice(0, 3)} ${yr}`;
    if (style === 'parts') return { day, month: months[mon], year: yr, weekday: days[dt.getUTCDay()] };
    return `${days[dt.getUTCDay()]}, ${day} ${months[mon]} ${yr}`;
  }
  function formatTime(t) {
    const m = String(t || '').match(/^(\d{1,2}):(\d{2})/);
    if (!m) return has(t) ? String(t) : '';
    let h = +m[1];
    const ap = h >= 12 ? 'PM' : 'AM';
    h = h % 12 || 12;
    return `${h}:${m[2]} ${ap}`;
  }

  /** Whitelist sanitizer for rich text (DOM based in browsers, regex fallback elsewhere). */
  const ALLOWED_TAGS = ['B', 'STRONG', 'I', 'EM', 'U', 'BR', 'P', 'DIV', 'SPAN', 'A', 'UL', 'OL', 'LI', 'FONT', 'H3', 'H4', 'BLOCKQUOTE'];
  const DROP_TAGS = ['SCRIPT', 'STYLE', 'IFRAME', 'OBJECT', 'EMBED', 'SVG', 'MATH', 'FORM', 'INPUT', 'TEXTAREA', 'SELECT', 'BUTTON', 'LINK', 'META', 'IMG', 'VIDEO', 'AUDIO'];
  const CSS_OK = /^(color|text-align|font-size|font-weight|font-style|text-decoration|text-decoration-line)$/i;
  function cleanStyle(css) {
    return String(css || '').split(';').map((p) => p.trim()).filter(Boolean).filter((p) => {
      const i = p.indexOf(':');
      if (i < 0) return false;
      const prop = p.slice(0, i).trim(), val = p.slice(i + 1).trim();
      return CSS_OK.test(prop) && !/(url|expression|javascript|@import)/i.test(val);
    }).join('; ');
  }
  function sanitizeHtml(html) {
    html = String(html || '');
    if (typeof DOMParser === 'undefined') {
      return html
        .replace(/<(script|style|iframe|object|embed|svg)[\s\S]*?<\/\1>/gi, '')
        .replace(/<\/?(?!\/?(b|strong|i|em|u|br|p|div|span|a|ul|ol|li|font|h3|h4|blockquote)\b)[a-z][^>]*>/gi, '')
        .replace(/\son[a-z]+\s*=\s*("[^"]*"|'[^']*'|[^\s>]+)/gi, '')
        .replace(/href\s*=\s*("|')\s*javascript:[^"']*\1/gi, 'href="#"');
    }
    const doc = new DOMParser().parseFromString(`<div>${html}</div>`, 'text/html');
    const walk = (node) => {
      Array.from(node.childNodes).forEach((ch) => {
        if (ch.nodeType === 8) { ch.remove(); return; }
        if (ch.nodeType !== 1) return;
        const tag = ch.tagName;
        if (DROP_TAGS.includes(tag)) { ch.remove(); return; }
        walk(ch);
        if (!ALLOWED_TAGS.includes(tag)) {
          while (ch.firstChild) ch.parentNode.insertBefore(ch.firstChild, ch);
          ch.remove();
          return;
        }
        Array.from(ch.attributes).forEach((a) => {
          const n = a.name.toLowerCase();
          if (n === 'href' && tag === 'A') {
            if (!/^(https?:|mailto:|tel:)/i.test(a.value.trim())) ch.setAttribute('href', '#');
          } else if (n === 'style') {
            const s = cleanStyle(a.value);
            if (s) ch.setAttribute('style', s); else ch.removeAttribute('style');
          } else if ((n === 'color' || n === 'size' || n === 'face') && tag === 'FONT') {
            // keep basic font formatting from execCommand
          } else if (n === 'align' && (tag === 'DIV' || tag === 'P')) {
            // keep alignment
          } else {
            ch.removeAttribute(a.name);
          }
        });
        if (tag === 'A') { ch.setAttribute('target', '_blank'); ch.setAttribute('rel', 'noopener noreferrer'); }
      });
    };
    walk(doc.body.firstChild);
    return doc.body.firstChild.innerHTML;
  }

  // ------------------------------------------------------------------
  // Typography, categories & styles
  // ------------------------------------------------------------------
  const FONTS = {
    'cormorant-montserrat': { label: 'Cormorant · Montserrat', head: "'Cormorant Garamond', Georgia, serif", body: "'Montserrat', 'Helvetica Neue', sans-serif", script: "'Great Vibes', cursive" },
    'playfair-lato': { label: 'Playfair · Lato', head: "'Playfair Display', Georgia, serif", body: "'Lato', 'Helvetica Neue', sans-serif", script: "'Allura', cursive" },
    'cinzel-raleway': { label: 'Cinzel · Raleway', head: "'Cinzel', Georgia, serif", body: "'Raleway', 'Helvetica Neue', sans-serif", script: "'Pinyon Script', cursive" },
    'italiana-jost': { label: 'Italiana · Jost', head: "'Italiana', Georgia, serif", body: "'Jost', 'Helvetica Neue', sans-serif", script: "'Great Vibes', cursive" },
    'dmserif-inter': { label: 'DM Serif · Inter', head: "'DM Serif Display', Georgia, serif", body: "'Inter', 'Helvetica Neue', sans-serif", script: "'Allura', cursive" },
    'marcellus-josefin': { label: 'Marcellus · Josefin', head: "'Marcellus', Georgia, serif", body: "'Josefin Sans', 'Helvetica Neue', sans-serif", script: "'Pinyon Script', cursive" },
    'bebas-poppins': { label: 'Bebas · Poppins', head: "'Bebas Neue', Impact, sans-serif", body: "'Poppins', 'Helvetica Neue', sans-serif", script: "'Allura', cursive" },
    'baskerville-lato': { label: 'Baskerville · Lato', head: "'Libre Baskerville', Georgia, serif", body: "'Lato', 'Helvetica Neue', sans-serif", script: "'Great Vibes', cursive" }
  };
  const FONT_HREF = 'https://fonts.googleapis.com/css2?family=Allura&family=Bebas+Neue&family=Cinzel:wght@400;600;700&family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400&family=DM+Serif+Display:ital@0;1&family=Great+Vibes&family=Inter:wght@300;400;500;600&family=Italiana&family=Jost:wght@300;400;500&family=Josefin+Sans:wght@300;400;600&family=Lato:wght@300;400;700&family=Libre+Baskerville:ital,wght@0,400;0,700;1,400&family=Marcellus&family=Montserrat:wght@300;400;500;600&family=Pinyon+Script&family=Playfair+Display:ital,wght@0,400;0,600;1,400&family=Poppins:wght@300;400;500;600&family=Raleway:wght@300;400;500;600&display=swap';

  const CATEGORIES = [
    { id: 'wedding', name: 'Wedding' },
    { id: 'traditional_wedding', name: 'Traditional Wedding' },
    { id: 'engagement', name: 'Engagement' },
    { id: 'birthday', name: 'Birthday' },
    { id: 'anniversary', name: 'Anniversary' },
    { id: 'graduation', name: 'Graduation' },
    { id: 'baby_shower', name: 'Baby Shower' },
    { id: 'bridal_shower', name: 'Bridal Shower' },
    { id: 'corporate', name: 'Corporate Events' },
    { id: 'conference', name: 'Conference' },
    { id: 'gala', name: 'Gala' },
    { id: 'dinner_party', name: 'Dinner Party' },
    { id: 'religious', name: 'Religious Events' },
    { id: 'family', name: 'Family Celebrations' },
    { id: 'save_the_date', name: 'Save the Date' }
  ];
  const STYLES = [
    { id: 'minimalist', name: 'Minimalist' }, { id: 'floral', name: 'Floral' }, { id: 'botanical', name: 'Botanical' },
    { id: 'elegant', name: 'Elegant' }, { id: 'luxury', name: 'Luxury' }, { id: 'classic', name: 'Classic' },
    { id: 'modern', name: 'Modern' }, { id: 'romantic', name: 'Romantic' }, { id: 'editorial', name: 'Editorial' },
    { id: 'african', name: 'African-inspired luxury' }, { id: 'traditional', name: 'Traditional' },
    { id: 'rustic', name: 'Rustic' }, { id: 'dark_luxury', name: 'Dark luxury' }
  ];
  const COUPLE_TYPES = ['wedding', 'traditional_wedding', 'engagement', 'anniversary', 'save_the_date'];

  // ------------------------------------------------------------------
  // Templates — 20 original designs over 10 layouts × 2 compositional variants
  // ------------------------------------------------------------------
  const P = (bg, surface, ink, muted, accent, accent2, line) => ({ bg, surface, ink, muted, accent, accent2, line });
  const TEMPLATES = [
    { id: 'jasmine_green', name: 'Jasmine Green', category: 'wedding', style: 'botanical', layout: 'floral', variant: 'corners', fonts: 'cormorant-montserrat',
      palette: P('#FBF8F1', '#FFFFFF', '#2F3A2F', '#6B7A68', '#5E7B57', '#C9B37E', '#DCE3D2'), flowers: ['#FFFFFF', '#F3EEDF', '#E8DFC6'], leaves: ['#7D9A72', '#5E7B57', '#A7BB98'],
      description: 'Ivory paper, green jasmine sprays in the corners and a centred serif composition.', fontsAllowed: ['cormorant-montserrat', 'playfair-lato', 'italiana-jost'] },
    { id: 'blush_peony', name: 'Blush Peony Wreath', category: 'bridal_shower', style: 'floral', layout: 'floral', variant: 'wreath', fonts: 'playfair-lato',
      palette: P('#FDF5F3', '#FFFFFF', '#4A2E33', '#8D6B70', '#C87F8A', '#E9C1B6', '#F2D9D5'), flowers: ['#F4C3C6', '#E79AA4', '#FBE3E1'], leaves: ['#9BB08F', '#7E9774', '#B9C8AC'],
      description: 'A round peony wreath frames the names, with soft blush paper.', fontsAllowed: ['playfair-lato', 'cormorant-montserrat', 'baskerville-lato'] },
    { id: 'vogue_ivory', name: 'Vogue Ivory', category: 'engagement', style: 'editorial', layout: 'editorial', variant: 'light', fonts: 'dmserif-inter',
      palette: P('#F7F3EC', '#FFFFFF', '#1D1B19', '#77706A', '#1D1B19', '#B08D57', '#D8D0C4'), description: 'Magazine-style masthead, oversized serif names and column details.', fontsAllowed: ['dmserif-inter', 'playfair-lato', 'italiana-jost'] },
    { id: 'midnight_press', name: 'Midnight Press', category: 'gala', style: 'dark_luxury', layout: 'editorial', variant: 'dark', fonts: 'italiana-jost',
      palette: P('#111214', '#1A1B1E', '#F2EDE4', '#A39C90', '#D6B36A', '#8C7448', '#33312D'), description: 'Black editorial cover with gold rules and a numbered issue feel.', fontsAllowed: ['italiana-jost', 'dmserif-inter', 'cinzel-raleway'] },
    { id: 'linen_minimal', name: 'Linen Minimal', category: 'save_the_date', style: 'minimalist', layout: 'minimal', variant: 'center', fonts: 'italiana-jost',
      palette: P('#F4F1EC', '#FAF8F5', '#2A2A28', '#8A877F', '#2A2A28', '#B9B2A5', '#DDD8CF'), description: 'Generous whitespace, hairline rule and numeric date.', fontsAllowed: ['italiana-jost', 'cormorant-montserrat', 'dmserif-inter'] },
    { id: 'graphite_line', name: 'Graphite Line', category: 'conference', style: 'modern', layout: 'minimal', variant: 'grid', fonts: 'dmserif-inter',
      palette: P('#FFFFFF', '#F5F6F8', '#16181D', '#6B7280', '#2952E3', '#16181D', '#E3E6EB'), description: 'Left-aligned Swiss grid with an accent bar for professional events.', fontsAllowed: ['dmserif-inter', 'bebas-poppins', 'marcellus-josefin'] },
    { id: 'golden_hour', name: 'Golden Hour', category: 'wedding', style: 'romantic', layout: 'fullbleed', variant: 'bottom', fonts: 'cormorant-montserrat',
      palette: P('#FFF9F2', '#FFFFFF', '#3B2A20', '#86705E', '#B9814A', '#E8C9A0', '#EBDCCB'), description: 'Full-bleed couple photograph with warm overlay and script names.', fontsAllowed: ['cormorant-montserrat', 'playfair-lato', 'baskerville-lato'] },
    { id: 'sunset_scholar', name: 'Sunset Scholar', category: 'graduation', style: 'modern', layout: 'fullbleed', variant: 'boxed', fonts: 'bebas-poppins',
      palette: P('#FFF7F0', '#FFFFFF', '#23202A', '#6E6877', '#E0662F', '#F4B860', '#F1E1D3'), description: 'Photo cover with a framed title box — bold and celebratory.', fontsAllowed: ['bebas-poppins', 'dmserif-inter', 'marcellus-josefin'] },
    { id: 'terracotta_table', name: 'Terracotta Table', category: 'dinner_party', style: 'rustic', layout: 'split', variant: 'left', fonts: 'baskerville-lato',
      palette: P('#F6EEE5', '#FBF6F0', '#3A2A22', '#8A6E5E', '#B5583A', '#D9A066', '#E6D5C4'), description: 'Split composition: image panel left, warm rustic typography right.', fontsAllowed: ['baskerville-lato', 'cormorant-montserrat', 'playfair-lato'] },
    { id: 'cobalt_summit', name: 'Cobalt Summit', category: 'corporate', style: 'modern', layout: 'split', variant: 'band', fonts: 'marcellus-josefin',
      palette: P('#F3F6FB', '#FFFFFF', '#0F1B33', '#5B6880', '#1F4FD1', '#0F1B33', '#D9E1EE'), description: 'Corporate split with a cobalt information band and clean sans text.', fontsAllowed: ['marcellus-josefin', 'dmserif-inter', 'bebas-poppins'] },
    { id: 'royal_monogram', name: 'Royal Monogram', category: 'anniversary', style: 'luxury', layout: 'monogram', variant: 'laurel', fonts: 'cinzel-raleway',
      palette: P('#FBF7EE', '#FFFFFF', '#2B2418', '#7D705C', '#A8853F', '#D8C08A', '#E7DCC4'), description: 'Gold laurel monogram crest with formal Cinzel lettering.', fontsAllowed: ['cinzel-raleway', 'cormorant-montserrat', 'baskerville-lato'] },
    { id: 'onyx_gold', name: 'Onyx & Gold', category: 'gala', style: 'dark_luxury', layout: 'monogram', variant: 'frame', fonts: 'cinzel-raleway',
      palette: P('#0D0D0F', '#17171A', '#EDE3CC', '#A69B83', '#C9A352', '#8E7333', '#2E2A22'), description: 'Onyx background, stepped gold frame and an engraved monogram.', fontsAllowed: ['cinzel-raleway', 'italiana-jost', 'marcellus-josefin'] },
    { id: 'kente_heritage', name: 'Kente Heritage', category: 'traditional_wedding', style: 'african', layout: 'african', variant: 'kente', fonts: 'marcellus-josefin',
      palette: P('#FBF4E6', '#FFFDF8', '#2A1D12', '#7A6450', '#C2410C', '#D4A017', '#E8D9BE'), pattern: ['#C2410C', '#D4A017', '#166534', '#1C1917'],
      description: 'Woven kente-inspired bands and warm heritage colours.', fontsAllowed: ['marcellus-josefin', 'cinzel-raleway', 'baskerville-lato'] },
    { id: 'savanna_gathering', name: 'Savanna Gathering', category: 'family', style: 'african', layout: 'african', variant: 'sun', fonts: 'cinzel-raleway',
      palette: P('#F5ECDD', '#FBF6EC', '#2E2116', '#806A52', '#9A4E1E', '#C98B3A', '#E3D2B6'), pattern: ['#9A4E1E', '#C98B3A', '#2E2116', '#E9D8B4'],
      description: 'Mud-cloth line motifs and a savanna sunrise crest.', fontsAllowed: ['cinzel-raleway', 'marcellus-josefin', 'cormorant-montserrat'] },
    { id: 'art_deco_noir', name: 'Art Deco Noir', category: 'birthday', style: 'dark_luxury', layout: 'geometric', variant: 'deco', fonts: 'italiana-jost',
      palette: P('#141316', '#1C1B1F', '#F1E7D2', '#A79D8B', '#D4AF6A', '#7E6A43', '#35322C'), description: 'Gatsby-era fan motif, stepped borders and gold linework.', fontsAllowed: ['italiana-jost', 'cinzel-raleway', 'bebas-poppins'] },
    { id: 'confetti_pop', name: 'Confetti Pop', category: 'birthday', style: 'modern', layout: 'geometric', variant: 'confetti', fonts: 'bebas-poppins',
      palette: P('#FFFDF7', '#FFFFFF', '#1F1B2E', '#6A6480', '#7C3AED', '#F59E0B', '#EEE8F7'), confetti: ['#7C3AED', '#F59E0B', '#EC4899', '#10B981', '#3B82F6'],
      description: 'Playful geometric confetti and bold stacked headlines.', fontsAllowed: ['bebas-poppins', 'dmserif-inter', 'marcellus-josefin'] },
    { id: 'sacred_grace', name: 'Sacred Grace', category: 'religious', style: 'traditional', layout: 'traditional', variant: 'arch', fonts: 'baskerville-lato',
      palette: P('#FAF7F0', '#FFFFFF', '#28262A', '#77727A', '#3F5E8C', '#C3A86B', '#E2DDD2'), description: 'A gentle cathedral arch frames formal, reverent wording.', fontsAllowed: ['baskerville-lato', 'cinzel-raleway', 'cormorant-montserrat'] },
    { id: 'heirloom_classic', name: 'Heirloom Classic', category: 'wedding', style: 'classic', layout: 'traditional', variant: 'double', fonts: 'cormorant-montserrat',
      palette: P('#FFFDF8', '#FFFFFF', '#262421', '#6E6A63', '#7A5C3A', '#B79E7A', '#E5DED2'), description: 'Double-ruled stationery card with ornamental flourishes.', fontsAllowed: ['cormorant-montserrat', 'baskerville-lato', 'cinzel-raleway'] },
    { id: 'olive_grove', name: 'Olive Grove', category: 'baby_shower', style: 'botanical', layout: 'botanical', variant: 'side', fonts: 'playfair-lato',
      palette: P('#F7F8F2', '#FFFFFF', '#2E3427', '#737B66', '#6F7F4F', '#C5B98C', '#DFE3D3'), leaves: ['#8A9A63', '#6F7F4F', '#AEB98A'], flowers: ['#F2E9C9', '#E7D9A8', '#FFFFFF'],
      description: 'A climbing olive vine along the edge with asymmetric text.', fontsAllowed: ['playfair-lato', 'cormorant-montserrat', 'italiana-jost'] },
    { id: 'fern_sage', name: 'Fern & Sage', category: 'engagement', style: 'elegant', layout: 'botanical', variant: 'garland', fonts: 'cormorant-montserrat',
      palette: P('#F2F4EF', '#FAFBF8', '#253027', '#6C786D', '#55705A', '#BFA77A', '#D7DED5'), leaves: ['#6E8C72', '#55705A', '#9DB39F'], flowers: ['#FFFFFF', '#EFE6D2', '#E4D3B4'],
      description: 'Hanging fern garland across the top with elegant centred names.', fontsAllowed: ['cormorant-montserrat', 'playfair-lato', 'italiana-jost'] },
    { id: 'dusty_blue_bloom', name: 'Dusty Blue Hydrangea', category: 'wedding', style: 'floral', layout: 'floral', variant: 'corners', fonts: 'cormorant-montserrat',
      palette: P('#F4F7FA', '#FFFFFF', '#233242', '#64768A', '#56789A', '#B8C9DB', '#D6E1EC'), flowers: ['#D4E3F2', '#A9C4DF', '#FFFFFF'], leaves: ['#7B959C', '#5C7780', '#A7BCC2'],
      description: 'Soft dusty-blue hydrangea sprays on cool porcelain stationery.', fontsAllowed: ['cormorant-montserrat', 'playfair-lato', 'italiana-jost'] },
    { id: 'champagne_silk', name: 'Champagne Silk', category: 'wedding', style: 'luxury', layout: 'monogram', variant: 'laurel', fonts: 'cinzel-raleway',
      palette: P('#FAF5EB', '#FFFFFF', '#352B1E', '#84745E', '#B79252', '#DFC696', '#EAE0CE'),
      description: 'Warm champagne silk palette with a gilded laurel crest.', fontsAllowed: ['cinzel-raleway', 'cormorant-montserrat', 'playfair-lato'] },
    { id: 'crimson_heritage', name: 'Crimson & Gold Heritage', category: 'traditional_wedding', style: 'traditional', layout: 'traditional', variant: 'double', fonts: 'cinzel-raleway',
      palette: P('#7A131B', '#8E1922', '#FCEBC8', '#E6C994', '#E6B85C', '#F7D78C', '#A62D36'),
      description: 'Regal crimson and embossed gold borders for traditional ceremonies.', fontsAllowed: ['cinzel-raleway', 'cormorant-montserrat', 'marcellus-josefin'] },
    { id: 'velvet_burgundy', name: 'Velvet Burgundy', category: 'wedding', style: 'romantic', layout: 'floral', variant: 'wreath', fonts: 'playfair-lato',
      palette: P('#FAF2F3', '#FFFFFF', '#4A1824', '#865460', '#7D2238', '#CFA1A8', '#E9D2D6'), flowers: ['#8E2840', '#C46C7E', '#F4D5DA'], leaves: ['#6C8167', '#4F654B', '#98AA92'],
      description: 'Deep burgundy roses woven into a romantic circular crest.', fontsAllowed: ['playfair-lato', 'cormorant-montserrat', 'baskerville-lato'] },
    { id: 'lavender_meadow', name: 'Lavender Meadow', category: 'bridal_shower', style: 'botanical', layout: 'botanical', variant: 'garland', fonts: 'playfair-lato',
      palette: P('#F7F4FA', '#FFFFFF', '#352A42', '#7A6E8A', '#7E65A3', '#C4B3DB', '#E4DCF0'), leaves: ['#8C9E82', '#6F8266', '#B3C0A8'], flowers: ['#C6B2E6', '#A78FD1', '#FFFFFF'],
      description: 'Delicate lavender sprigs draped over soft lilac stationery.', fontsAllowed: ['playfair-lato', 'cormorant-montserrat', 'italiana-jost'] },
    { id: 'pearl_cathedral', name: 'Pearl Cathedral Arch', category: 'wedding', style: 'classic', layout: 'traditional', variant: 'arch', fonts: 'cormorant-montserrat',
      palette: P('#FCFBF8', '#FFFFFF', '#2B2825', '#76706A', '#9A8466', '#C8B89E', '#E6E0D6'),
      description: 'Architectural pearl arch with heirloom calligraphy.', fontsAllowed: ['cormorant-montserrat', 'baskerville-lato', 'cinzel-raleway'] },
    { id: 'eucalyptus_mist', name: 'Eucalyptus Mist', category: 'wedding', style: 'botanical', layout: 'botanical', variant: 'side', fonts: 'cormorant-montserrat',
      palette: P('#F3F6F3', '#FFFFFF', '#24322A', '#64766B', '#4F7462', '#B7C7BC', '#D6E0D9'), leaves: ['#6C917D', '#4F7462', '#9DB8A8'], flowers: ['#FFFFFF', '#E8EFEA', '#D5E2DA'],
      description: 'Silver-green eucalyptus branch climbing an asymmetric editorial card.', fontsAllowed: ['cormorant-montserrat', 'playfair-lato', 'italiana-jost'] },
    { id: 'rose_gold_atelier', name: 'Rose Gold Atelier', category: 'engagement', style: 'luxury', layout: 'monogram', variant: 'frame', fonts: 'italiana-jost',
      palette: P('#FDF7F5', '#FFFFFF', '#3E2B2A', '#8D7270', '#C4847A', '#E2B6AE', '#F0DDD9'),
      description: 'Stepped rose-gold geometric frame with diamond monogram.', fontsAllowed: ['italiana-jost', 'cinzel-raleway', 'cormorant-montserrat'] },
    { id: 'ivory_editorial', name: 'Ivory Editorial', category: 'wedding', style: 'editorial', layout: 'editorial', variant: 'light', fonts: 'playfair-lato',
      palette: P('#FBF9F5', '#FFFFFF', '#1E1D1B', '#747068', '#8F734B', '#C9B38C', '#E3DDD2'),
      description: 'Clean fashion-magazine wedding layout with full-width portrait frame.', fontsAllowed: ['playfair-lato', 'dmserif-inter', 'italiana-jost'] },
    { id: 'coastal_azure', name: 'Coastal Azure', category: 'save_the_date', style: 'minimalist', layout: 'minimal', variant: 'center', fonts: 'italiana-jost',
      palette: P('#F2F7FA', '#FFFFFF', '#1C3144', '#657C91', '#2B6CB0', '#90B8DC', '#D4E4F0'),
      description: 'Airy Mediterranean blue typography and minimalist numeric date.', fontsAllowed: ['italiana-jost', 'cormorant-montserrat', 'dmserif-inter'] },
    { id: 'emerald_soiree', name: 'Emerald Soirée', category: 'gala', style: 'dark_luxury', layout: 'geometric', variant: 'deco', fonts: 'cinzel-raleway',
      palette: P('#0C221B', '#133027', '#F2E7CE', '#A6B9AE', '#D4AF5A', '#8B743B', '#23473B'),
      description: 'Deep emerald velvet with Art Deco gold fan motifs.', fontsAllowed: ['cinzel-raleway', 'italiana-jost', 'marcellus-josefin'] },
    { id: 'terracotta_bloom', name: 'Terracotta & Rust', category: 'wedding', style: 'rustic', layout: 'floral', variant: 'corners', fonts: 'baskerville-lato',
      palette: P('#FAF3EC', '#FFFFFF', '#3D271E', '#8A6A5B', '#B85A3A', '#DFAC80', '#EBDAC9'), flowers: ['#C96B4B', '#E3A47B', '#F7DFC9'], leaves: ['#7E8A63', '#5F6B47', '#A5AE8B'],
      description: 'Sun-baked terracotta florals on warm textured linen.', fontsAllowed: ['baskerville-lato', 'cormorant-montserrat', 'playfair-lato'] },
    { id: 'blossom_garden', name: 'Cherry Blossom Garden', category: 'engagement', style: 'romantic', layout: 'fullbleed', variant: 'bottom', fonts: 'cormorant-montserrat',
      palette: P('#FEF6F8', '#FFFFFF', '#42242E', '#8C6672', '#D47692', '#F2B8C8', '#F4DAE2'),
      description: 'Full-bleed romantic photograph framed with cherry-blossom rose accents.', fontsAllowed: ['cormorant-montserrat', 'playfair-lato', 'italiana-jost'] },
    { id: 'royal_indigo', name: 'Royal Indigo Summit', category: 'corporate', style: 'classic', layout: 'minimal', variant: 'grid', fonts: 'marcellus-josefin',
      palette: P('#F5F6FA', '#FFFFFF', '#181E3B', '#5D6585', '#31449C', '#B89B5E', '#DCE0EE'),
      description: 'Executive indigo grid with crisp hierarchy for summits and corporate dinners.', fontsAllowed: ['marcellus-josefin', 'dmserif-inter', 'bebas-poppins'] },
    { id: 'soft_cloud', name: 'Soft Cloud & Gold', category: 'baby_shower', style: 'minimalist', layout: 'floral', variant: 'wreath', fonts: 'playfair-lato',
      palette: P('#F8FAFC', '#FFFFFF', '#2F3E4E', '#748699', '#7BA0C2', '#D9BE7A', '#E1E9F2'), flowers: ['#DCE9F5', '#F7E7BD', '#FFFFFF'], leaves: ['#A2B8A4', '#86A089', '#C3D3C4'],
      description: 'Gentle pastel clouds and golden accents for baby celebrations.', fontsAllowed: ['playfair-lato', 'cormorant-montserrat', 'italiana-jost'] },
    { id: 'golden_jubilee', name: 'Golden Jubilee', category: 'anniversary', style: 'luxury', layout: 'split', variant: 'band', fonts: 'cinzel-raleway',
      palette: P('#FBF8F0', '#FFFFFF', '#2B2214', '#7C6D55', '#B68934', '#E0C27E', '#E8DEC8'),
      description: 'Editorial split-photo anniversary design with a luminous gold banner.', fontsAllowed: ['cinzel-raleway', 'cormorant-montserrat', 'playfair-lato'] }
  ];
  const TEMPLATE_MAP = {};
  TEMPLATES.forEach((t) => { TEMPLATE_MAP[t.id] = t; });

  // ------------------------------------------------------------------
  // Original SVG artwork primitives
  // ------------------------------------------------------------------
  function leaf(x, y, len, ang, color, w) {
    const wd = (w || 0.38) * len;
    return `<path transform="translate(${x.toFixed(1)} ${y.toFixed(1)}) rotate(${ang.toFixed(1)})" d="M0 0 C ${(wd).toFixed(1)} ${(-len * 0.3).toFixed(1)}, ${(wd).toFixed(1)} ${(-len * 0.75).toFixed(1)}, 0 ${(-len).toFixed(1)} C ${(-wd).toFixed(1)} ${(-len * 0.75).toFixed(1)}, ${(-wd).toFixed(1)} ${(-len * 0.3).toFixed(1)}, 0 0Z" fill="${color}"/>`;
  }
  function bloom(cx, cy, r, petals, colors, rnd) {
    let s = '';
    const rot = rnd() * 360;
    for (let layer = 0; layer < 2; layer++) {
      const rr = r * (layer ? 0.62 : 1);
      const col = colors[layer % colors.length];
      for (let i = 0; i < petals; i++) {
        const a = rot + (360 / petals) * i + layer * (180 / petals);
        s += `<ellipse cx="${cx.toFixed(1)}" cy="${(cy - rr * 0.55).toFixed(1)}" rx="${(rr * 0.42).toFixed(1)}" ry="${(rr * 0.6).toFixed(1)}" fill="${col}" stroke="rgba(0,0,0,0.06)" stroke-width="0.6" transform="rotate(${a.toFixed(1)} ${cx.toFixed(1)} ${cy.toFixed(1)})"/>`;
      }
    }
    s += `<circle cx="${cx.toFixed(1)}" cy="${cy.toFixed(1)}" r="${(r * 0.2).toFixed(1)}" fill="${colors[2] || '#E2C27B'}"/>`;
    return s;
  }
  function stem(points, color, width) {
    let d = `M${points[0][0]} ${points[0][1]}`;
    for (let i = 1; i < points.length; i++) {
      const [x0, y0] = points[i - 1], [x1, y1] = points[i];
      d += ` Q ${((x0 + x1) / 2 + (y1 - y0) * 0.18).toFixed(1)} ${((y0 + y1) / 2 - (x1 - x0) * 0.18).toFixed(1)} ${x1} ${y1}`;
    }
    return `<path d="${d}" fill="none" stroke="${color}" stroke-width="${width || 1.4}" stroke-linecap="round"/>`;
  }
  function spray(x, y, scale, angle, t, rnd) {
    const L = t.leaves || [t.palette.accent, t.palette.accent2, t.palette.muted];
    const F = t.flowers || [t.palette.surface, t.palette.accent2, t.palette.accent];
    let s = `<g transform="translate(${x} ${y}) rotate(${angle}) scale(${scale})">`;
    s += stem([[0, 0], [40, -30], [90, -42], [140, -38]], L[1], 1.6);
    s += stem([[0, 0], [30, -55], [55, -105]], L[1], 1.4);
    for (let i = 0; i < 9; i++) {
      const px = 15 + i * 14, py = -25 - Math.sin(i / 3) * 14;
      s += leaf(px, py, 18 + rnd() * 10, -70 + rnd() * 50 + (i % 2 ? 60 : -20), L[i % L.length]);
    }
    for (let i = 0; i < 6; i++) {
      s += leaf(22 + i * 6, -40 - i * 11, 15 + rnd() * 8, (i % 2 ? 40 : -50), L[(i + 1) % L.length]);
    }
    s += bloom(58, -48, 22, 6, F, rnd);
    s += bloom(112, -36, 15, 5, F, rnd);
    s += bloom(36, -92, 12, 5, F, rnd);
    for (let i = 0; i < 7; i++) s += `<circle cx="${(70 + rnd() * 70).toFixed(1)}" cy="${(-60 - rnd() * 40).toFixed(1)}" r="${(1.6 + rnd() * 2).toFixed(1)}" fill="${t.palette.accent2}" opacity="0.8"/>`;
    return s + '</g>';
  }
  function wreath(cx, cy, r, t, rnd) {
    const L = t.leaves || [t.palette.accent];
    const F = t.flowers || [t.palette.accent2, t.palette.surface, t.palette.accent];
    let s = `<circle cx="${cx}" cy="${cy}" r="${r}" fill="none" stroke="${L[1]}" stroke-width="1.2" opacity="0.7"/>`;
    for (let i = 0; i < 34; i++) {
      const a = (i / 34) * Math.PI * 2;
      const x = cx + Math.cos(a) * r, y = cy + Math.sin(a) * r;
      s += leaf(x, y, 16 + rnd() * 9, (a * 180) / Math.PI + (i % 2 ? 40 : 140), L[i % L.length]);
    }
    [[-0.6, 26], [0.25, 20], [2.4, 24], [3.4, 16], [1.4, 14]].forEach(([a, sz]) => {
      s += bloom(cx + Math.cos(a) * r, cy + Math.sin(a) * r, sz, 6, F, rnd);
    });
    return s;
  }
  function laurel(cx, cy, r, color, rnd) {
    let s = '';
    [-1, 1].forEach((side) => {
      for (let i = 0; i < 11; i++) {
        const a = Math.PI / 2 + side * (0.35 + i * 0.22);
        const x = cx + Math.cos(a) * r, y = cy + Math.sin(a) * r;
        s += leaf(x, y, 15 + rnd() * 3, (a * 180) / Math.PI + (side > 0 ? -60 : 240), color, 0.32);
      }
    });
    return s;
  }
  function kenteBand(w, h, cols, rnd) {
    let s = `<rect width="${w}" height="${h}" fill="${cols[3]}"/>`;
    const cell = h / 2;
    for (let x = 0, i = 0; x < w; x += cell, i++) {
      s += `<rect x="${x}" y="0" width="${cell}" height="${cell}" fill="${cols[i % 3]}"/>`;
      s += `<rect x="${x}" y="${cell}" width="${cell}" height="${cell}" fill="${cols[(i + 1) % 3]}"/>`;
      s += `<rect x="${x + cell * 0.3}" y="${cell * 0.3}" width="${cell * 0.4}" height="${cell * 0.4}" fill="${cols[3]}"/>`;
      if (i % 3 === 0) s += `<path d="M${x} ${cell} L${x + cell / 2} ${cell * 1.5} L${x + cell} ${cell}" fill="none" stroke="${cols[3]}" stroke-width="2"/>`;
    }
    return s;
  }
  function mudcloth(w, h, cols) {
    let s = `<rect width="${w}" height="${h}" fill="${cols[2]}"/>`;
    for (let x = 6; x < w; x += 22) {
      s += `<path d="M${x} 4 l6 ${h / 2 - 4} l-6 ${h / 2 - 4}" fill="none" stroke="${cols[3]}" stroke-width="1.6"/>`;
      s += `<circle cx="${x + 13}" cy="${h / 2}" r="2.2" fill="${cols[1]}"/>`;
    }
    return s;
  }
  function sunburst(cx, cy, r, cols) {
    let s = '';
    for (let i = 0; i < 24; i++) {
      const a = Math.PI + (i / 23) * Math.PI;
      s += `<line x1="${(cx + Math.cos(a) * r * 0.55).toFixed(1)}" y1="${(cy + Math.sin(a) * r * 0.55).toFixed(1)}" x2="${(cx + Math.cos(a) * r).toFixed(1)}" y2="${(cy + Math.sin(a) * r).toFixed(1)}" stroke="${cols[i % 2 ? 1 : 0]}" stroke-width="2" stroke-linecap="round"/>`;
    }
    s += `<path d="M${cx - r * 0.45} ${cy} A ${r * 0.45} ${r * 0.45} 0 0 1 ${cx + r * 0.45} ${cy}Z" fill="${cols[1]}"/>`;
    s += `<line x1="${cx - r * 1.05}" y1="${cy}" x2="${cx + r * 1.05}" y2="${cy}" stroke="${cols[0]}" stroke-width="2"/>`;
    return s;
  }
  function decoFan(cx, cy, r, color) {
    let s = '';
    for (let i = 0; i < 4; i++) {
      const rr = r * (1 - i * 0.2);
      s += `<path d="M${cx - rr} ${cy} A ${rr} ${rr} 0 0 1 ${cx + rr} ${cy}" fill="none" stroke="${color}" stroke-width="${i ? 1 : 1.6}"/>`;
    }
    for (let i = 0; i <= 12; i++) {
      const a = Math.PI + (i / 12) * Math.PI;
      s += `<line x1="${cx}" y1="${cy}" x2="${(cx + Math.cos(a) * r).toFixed(1)}" y2="${(cy + Math.sin(a) * r).toFixed(1)}" stroke="${color}" stroke-width="0.8" opacity="0.8"/>`;
    }
    return s;
  }
  function confetti(w, h, cols, rnd, count) {
    let s = '';
    for (let i = 0; i < count; i++) {
      const x = rnd() * w, y = rnd() * h, c = cols[i % cols.length], k = i % 4, r = 3 + rnd() * 6, a = rnd() * 180;
      if (k === 0) s += `<circle cx="${x.toFixed(1)}" cy="${y.toFixed(1)}" r="${r.toFixed(1)}" fill="${c}"/>`;
      else if (k === 1) s += `<rect x="${x.toFixed(1)}" y="${y.toFixed(1)}" width="${(r * 2).toFixed(1)}" height="${(r * 0.8).toFixed(1)}" rx="1" fill="${c}" transform="rotate(${a.toFixed(0)} ${x.toFixed(1)} ${y.toFixed(1)})"/>`;
      else if (k === 2) s += `<path d="M${x.toFixed(1)} ${y.toFixed(1)} l${r} ${(r * 1.7).toFixed(1)} l${(-r * 2).toFixed(1)} 0z" fill="${c}" transform="rotate(${a.toFixed(0)} ${x.toFixed(1)} ${y.toFixed(1)})"/>`;
      else s += `<path d="M${x.toFixed(1)} ${y.toFixed(1)} q ${r} ${-r} ${(r * 2).toFixed(1)} 0 t ${(r * 2).toFixed(1)} 0" fill="none" stroke="${c}" stroke-width="2" stroke-linecap="round"/>`;
    }
    return s;
  }
  function flourish(cx, cy, w, color) {
    const h = w / 2;
    return `<path d="M${cx - h} ${cy} C ${cx - h * 0.7} ${cy - 14}, ${cx - h * 0.35} ${cy + 14}, ${cx - 8} ${cy} C ${cx - 4} ${cy - 6}, ${cx + 4} ${cy - 6}, ${cx + 8} ${cy} C ${cx + h * 0.35} ${cy + 14}, ${cx + h * 0.7} ${cy - 14}, ${cx + h} ${cy}" fill="none" stroke="${color}" stroke-width="1.2"/><circle cx="${cx}" cy="${cy - 4}" r="2.4" fill="${color}"/>`;
  }
  function vine(x, h, t, rnd, side) {
    const L = t.leaves || [t.palette.accent];
    const F = t.flowers || [t.palette.accent2];
    let s = '';
    const pts = [];
    for (let y = 0; y <= h; y += 40) pts.push([x + Math.sin(y / 60) * 10 * side, y]);
    s += stem(pts, L[1], 1.6);
    for (let y = 14; y < h; y += 17) {
      const px = x + Math.sin(y / 60) * 10 * side;
      s += leaf(px, y, 16 + rnd() * 8, (y / 17) % 2 ? 50 + rnd() * 30 : -120 - rnd() * 30, L[Math.floor(y / 17) % L.length]);
    }
    for (let y = 60; y < h; y += 130) {
      s += `<circle cx="${(x + 10 * side).toFixed(1)}" cy="${y}" r="4.2" fill="${F[0]}" stroke="${L[1]}" stroke-width="0.8"/><circle cx="${(x + 16 * side).toFixed(1)}" cy="${y + 9}" r="3.4" fill="${F[1] || F[0]}" stroke="${L[1]}" stroke-width="0.8"/>`;
    }
    return s;
  }
  function garland(w, t, rnd) {
    const L = t.leaves || [t.palette.accent];
    const F = t.flowers || [t.palette.accent2];
    let s = `<path d="M-10 10 Q ${w / 2} 90 ${w + 10} 10" fill="none" stroke="${L[1]}" stroke-width="1.6"/>`;
    for (let i = 0; i <= 26; i++) {
      const tt = i / 26, x = -10 + (w + 20) * tt, y = 10 + 80 * 4 * tt * (1 - tt) * 0.5 * 2 * 0.5 * 2 * 0.5;
      const yy = 10 + (1 - Math.pow(2 * tt - 1, 2)) * 40;
      s += leaf(x, yy, 18 + rnd() * 10, i % 2 ? 160 + rnd() * 30 : 200 - rnd() * 30, L[i % L.length]);
      if (i % 2 === 0) s += leaf(x, yy, 14 + rnd() * 8, i % 4 ? 120 : 240, L[(i + 1) % L.length]);
      void y;
    }
    [0.22, 0.5, 0.78].forEach((tt, k) => {
      const x = -10 + (w + 20) * tt, yy = 10 + (1 - Math.pow(2 * tt - 1, 2)) * 40;
      s += bloom(x, yy + 4, k === 1 ? 17 : 12, 6, [F[0], F[1] || F[0], t.palette.accent2], rnd);
    });
    return s;
  }
  function svgWrap(w, h, inner, cls, extra) {
    return `<svg class="${cls}" viewBox="0 0 ${w} ${h}" preserveAspectRatio="${extra || 'xMidYMid meet'}" aria-hidden="true" focusable="false">${inner}</svg>`;
  }
  function samplePhoto(t, seedLabel) {
    const p = t.palette;
    const rnd = seeded(t.id + (seedLabel || ''));
    let shapes = '';
    for (let i = 0; i < 6; i++) shapes += `<circle cx="${(rnd() * 600).toFixed(0)}" cy="${(rnd() * 800).toFixed(0)}" r="${(80 + rnd() * 160).toFixed(0)}" fill="${i % 2 ? p.accent2 : p.accent}" opacity="${(0.18 + rnd() * 0.2).toFixed(2)}"/>`;
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 800"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="${p.accent2}"/><stop offset="1" stop-color="${p.accent}"/></linearGradient></defs><rect width="600" height="800" fill="url(#g)"/>${shapes}<path d="M0 620 Q 150 540 300 600 T 600 580 V800 H0Z" fill="${p.ink}" opacity="0.25"/><circle cx="300" cy="380" r="70" fill="${p.surface}" opacity="0.35"/><path d="M200 560 Q 300 430 400 560Z" fill="${p.surface}" opacity="0.3"/></svg>`;
    return 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg).replace(/'/g, '%27').replace(/\(/g, '%28').replace(/\)/g, '%29');
  }

  // ------------------------------------------------------------------
  // Content model
  // ------------------------------------------------------------------
  const SECTION_META = {
    basic: { label: 'Basic Information', icon: '✦', flow: true },
    family: { label: 'Family Information', icon: '❦', flow: true },
    announcement: { label: 'Custom Announcement', icon: '✎', flow: true },
    ceremony: { label: 'Ceremony', icon: '⛪', flow: true },
    gallery: { label: 'Photo Gallery', icon: '▦', flow: true },
    reception: { label: 'Reception', icon: '🥂', flow: true },
    schedule: { label: 'Event Schedule', icon: '⏱', flow: true },
    dresscode: { label: 'Dress Code', icon: '👗', flow: true },
    qrpass: { label: 'QR Entry Pass', icon: '⊞', flow: true },
    guestbook: { label: 'Guestbook', icon: '✍', flow: true },
    gifts: { label: 'Gift Information', icon: '🎁', flow: true },
    thanks: { label: 'Thank You Notes', icon: '♡', flow: true },
    music: { label: 'Background Music', icon: '♫', flow: false },
    envelope: { label: 'Envelope', icon: '✉', flow: false },
    share: { label: 'Social Sharing', icon: '⤴', flow: false }
  };
  const DEFAULT_ORDER = ['basic', 'family', 'announcement', 'ceremony', 'gallery', 'reception', 'schedule', 'dresscode', 'qrpass', 'gifts', 'thanks'];

  const uid = () => Math.random().toString(36).slice(2, 10);

  function defaultContent(type) {
    type = type || 'wedding';
    const couple = COUPLE_TYPES.includes(type);
    return {
      schema: 1,
      lang: 'en',
      eventType: type,
      order: DEFAULT_ORDER.slice(),
      style: { accent: '', fontPair: '' },
      customCard: {
        enabled: false,
        imageUrl: '',
        x: 50,
        y: 78,
        qrSize: 124,
        badgeStyle: 'glass',
        textColor: '#111827',
        qrColor: '#09090B',
        showName: true,
        showCategory: true,
        showRef: true
      },
      sections: {
        basic: {
          enabled: true, eventTitle: '', eventType: type, hostNames: '', hostDescription: '', brideName: '', groomName: '',
          brideParents: '', groomParents: '', headline: '', message: '', intro: '',
          show: { eventTitle: true, hostNames: !couple, hostDescription: false, brideName: couple, groomName: couple, brideParents: couple, groomParents: couple, headline: true, message: true, intro: false }
        },
        family: { enabled: false, title: 'Our Families', groups: [] },
        announcement: { enabled: false, title: '', blocks: [] },
        ceremony: { enabled: true, title: couple ? 'Ceremony' : 'Event Details', items: [] },
        gallery: { enabled: false, title: 'Our Moments', layout: 'grid', placement: 'top', photos: [] },
        reception: { enabled: false, title: 'Reception', welcome: '', details: '', items: [] },
        schedule: { enabled: false, title: 'Programme', items: [] },
        dresscode: { enabled: false, title: 'Dress Code', description: '', styleLabel: '', colors: [], examples: '', images: [] },
        qrpass: { enabled: true, title: 'Entry QR Pass', subtitle: 'Present this QR code at the venue entrance for instant check-in', size: 164, darkColor: '', showGuestName: true, showCategory: true, showRef: true },
        guestbook: { enabled: false, title: 'Guestbook', prompt: '', moderation: true, askAttendance: false },
        gifts: { enabled: false, title: 'Gifts', message: '', registryText: '', registryUrl: '', mobileEnabled: false, mobileProvider: '', mobileNumber: '', mobileName: '', bankEnabled: false, bankName: '', bankAccountName: '', bankAccountNumber: '', bankBranch: '', instructions: '' },
        thanks: { enabled: false, heading: 'Thank You', html: '', image: '' },
        music: { enabled: false, url: '', title: '', autoplay: false, volume: 0.6 },
        envelope: { enabled: false, style: 'classic', color: '#E9DCC9', liner: '#B8955A', background: '#2B2420', sealText: '' },
        share: { enabled: false, message: 'You are warmly invited!' }
      }
    };
  }

  /** Deep-merge saved content over defaults so new fields never break old drafts. */
  function normalizeContent(c) {
    const base = defaultContent((c && c.eventType) || 'wedding');
    if (!c || typeof c !== 'object') return base;
    const out = JSON.parse(JSON.stringify(base));
    out.lang = c.lang === 'sw' ? 'sw' : 'en';
    out.eventType = c.eventType || base.eventType;
    out.style = Object.assign(out.style, c.style || {});
    out.customCard = Object.assign(out.customCard, c.customCard || {});
    const keys = Object.keys(SECTION_META);
    keys.forEach((k) => {
      if (c.sections && c.sections[k] && typeof c.sections[k] === 'object') {
        out.sections[k] = Object.assign(out.sections[k], c.sections[k]);
        if (k === 'basic') out.sections.basic.show = Object.assign({}, base.sections.basic.show, (c.sections.basic && c.sections.basic.show) || {});
        if (k === 'gallery' && !['top', 'middle', 'bottom'].includes(out.sections.gallery.placement)) {
          out.sections.gallery.placement = 'top';
        }
      }
    });
    if (Array.isArray(c.order)) {
      out.order = c.order.filter((k) => SECTION_META[k] && SECTION_META[k].flow).filter((k, i, a) => a.indexOf(k) === i);
      if (!out.order.includes('qrpass')) {
        out.order.push('qrpass');
      }
    }
    return out;
  }

  function detectType(ev) {
    const t = `${ev.category_slug || ''} ${ev.category_name || ''} ${ev.title || ''} ${ev.description || ''}`.toLowerCase();
    const rules = [
      ['traditional_wedding', /(traditional wedding|send-?off|kitchen party|mahari|ruracio|introduction ceremony)/],
      ['engagement', /(engagement|engaged|proposal)/], ['bridal_shower', /(bridal shower|hen party)/],
      ['anniversary', /(anniversary|jubilee)/], ['wedding', /(wedding|matrimony|bride|groom)/],
      ['baby_shower', /(baby shower|gender reveal)/], ['graduation', /(graduation|commencement|convocation)/],
      ['birthday', /(birthday|turning \d+)/], ['conference', /(conference|symposium|summit|seminar|forum|expo)/],
      ['gala', /(gala|awards)/], ['corporate', /(corporate|company|launch|executive|business)/],
      ['dinner_party', /(dinner|soiree|cocktail)/], ['religious', /(church|mosque|religious|ordination|baptism|prayer|spiritual)/],
      ['save_the_date', /(save the date)/], ['family', /(family|reunion|celebration of life)/]
    ];
    for (const [k, re] of rules) if (re.test(t)) return k;
    return 'family';
  }

  function contentFromEvent(ev, typeOverride) {
    ev = ev || {};
    const type = typeOverride || detectType(ev);
    const c = defaultContent(type);
    const b = c.sections.basic;
    b.eventTitle = ev.title || '';
    b.brideName = '';
    b.groomName = '';
    b.show.eventTitle = true;
    b.show.brideName = false;
    b.show.groomName = false;
    const desc = String(ev.description || '');
    const dress = desc.match(/dress\s*code\s*[:\-]\s*([^.\n;]+)/i);
    b.message = desc.replace(/dress\s*code\s*[:\-]\s*[^.\n;]+\.?/ig, '').trim();
    if (COUPLE_TYPES.includes(type)) {
      b.headline = type === 'engagement' ? 'Engagement Celebration' : 'Wedding Invitation';
    } else {
      b.hostNames = '';
      b.headline = (CATEGORIES.find((x) => x.id === type) || {}).name || '';
    }
    if (has(ev.start_date) || has(ev.venue_name)) {
      c.sections.ceremony.items.push({
        id: uid(), title: COUPLE_TYPES.includes(type) ? 'Ceremony' : (ev.title || 'Main Event'),
        date: String(ev.start_date || '').slice(0, 10), start: String(ev.start_time || '').slice(0, 5), end: String(ev.end_time || '').slice(0, 5),
        venue: ev.venue_name || '', address: ev.venue_address || '', mapUrl: safeLink(ev.google_maps_link), description: ''
      });
    }
    if (dress) { c.sections.dresscode.enabled = true; c.sections.dresscode.styleLabel = dress[1].trim(); }
    return c;
  }

  /** Rich sample content for gallery thumbnails & template previews (clearly sample data). */
  function sampleContent(t) {
    const type = t.category;
    const c = defaultContent(type);
    const b = c.sections.basic;
    const s = c.sections;
    const samples = {
      wedding: ['Amani & Zawadi', 'Together with their families', 'Request the pleasure of your company as we begin our forever.'],
      traditional_wedding: ['Baraka & Imani', 'Traditional Wedding Ceremony', 'Join our families as we honour our heritage and unite in marriage.'],
      engagement: ['Neema & Tumaini', 'We are engaged', 'Celebrate the beginning of our next chapter with us.'],
      anniversary: ['Joseph & Grace', '25 Years of Love', 'Join us as we renew our vows and celebrate a silver jubilee.'],
      save_the_date: ['Lulu & Kito', 'Save the Date', 'Formal invitation to follow.'],
      birthday: ["Asha's 30th", 'A Birthday Celebration', 'An evening of music, dinner and dancing in honour of Asha.'],
      graduation: ['Class of 2026', 'Graduation Celebration', 'Celebrating the achievements of Daudi Mollel, BSc Engineering.'],
      baby_shower: ['Baby Mwakyusa', 'A Baby Shower', 'Showering love on a little one on the way.'],
      bridal_shower: ['For Rehema', 'Bridal Shower', 'Brunch, blooms and blessings for the bride-to-be.'],
      corporate: ['Annual Leadership Forum', 'Corporate Invitation', 'An evening of strategy, recognition and networking.'],
      conference: ['East Africa Tech Summit', 'Conference 2026', 'Two days of keynotes, workshops and partnerships.'],
      gala: ['The Starlight Gala', 'An Evening of Distinction', 'Black-tie dinner and awards in support of education.'],
      dinner_party: ['Supper at the Farmhouse', 'A Dinner Party', 'Long tables, slow food and good company.'],
      religious: ['Ordination Service', 'A Sacred Celebration', 'With gratitude, we invite you to worship and fellowship with us.'],
      family: ['Mushi Family Reunion', 'Family Celebration', 'Three generations, one table. Come home and celebrate with us.']
    };
    const [name, headline, msg] = samples[type] || samples.family;
    b.eventTitle = name; b.headline = headline; b.message = msg;
    if (COUPLE_TYPES.includes(type)) { const parts = name.split(' & '); b.brideName = parts[0]; b.groomName = parts[1] || ''; b.brideParents = 'Daughter of Mr. & Mrs. Ndege'; b.groomParents = 'Son of Mr. & Mrs. Komba'; }
    else { b.hostNames = type === 'corporate' || type === 'conference' || type === 'gala' ? 'Leula Partners Ltd' : 'The Family'; }
    s.ceremony.items = [{ id: 'c1', title: COUPLE_TYPES.includes(type) ? 'Ceremony' : 'Main Event', date: '2026-12-19', start: '15:00', end: '17:00', venue: 'Azania Front Cathedral', address: 'Sokoine Drive, Dar es Salaam', mapUrl: '', description: '' }];
    s.reception.enabled = COUPLE_TYPES.includes(type);
    s.reception.items = [{ id: 'r1', title: 'Reception', date: '2026-12-19', start: '18:30', end: '23:00', venue: 'Serena Gardens', address: 'Ohio Street, Dar es Salaam', mapUrl: '', description: 'Dinner, toasts and dancing.' }];
    s.gallery.enabled = ['fullbleed', 'split', 'editorial'].includes(t.layout);
    s.gallery.photos = [{ url: samplePhoto(t, 'a'), fx: 50, fy: 50, zoom: 1 }, { url: samplePhoto(t, 'b'), fx: 50, fy: 50, zoom: 1 }];
    s.schedule.enabled = true;
    s.schedule.items = [{ id: 's1', time: '15:00', name: 'Arrival', description: 'Welcome drinks', location: '' }, { id: 's2', time: '16:00', name: 'Main programme', description: '', location: '' }, { id: 's3', time: '19:00', name: 'Dinner', description: '', location: '' }];
    s.dresscode.enabled = true; s.dresscode.styleLabel = type === 'gala' ? 'Black Tie' : 'Formal'; s.dresscode.colors = [t.palette.accent, t.palette.accent2, t.palette.ink];
    return c;
  }

  // ------------------------------------------------------------------
  // Rendering
  // ------------------------------------------------------------------
  function themeVars(t, c) {
    const p = t.palette;
    const fontKey = (c.style && c.style.fontPair && (t.fontsAllowed || []).includes(c.style.fontPair)) ? c.style.fontPair : t.fonts;
    const f = FONTS[fontKey] || FONTS['cormorant-montserrat'];
    const accent = hex(c.style && c.style.accent, p.accent);
    return `--ie-bg:${p.bg};--ie-surface:${p.surface};--ie-ink:${p.ink};--ie-muted:${p.muted};--ie-accent:${accent};--ie-accent2:${p.accent2};--ie-line:${p.line};--ie-head:${f.head};--ie-body:${f.body};--ie-script:${f.script};`;
  }

  function coverInfo(c) {
    const b = c.sections.basic, show = b.show || {};
    const vis = (k) => show[k] !== false && has(b[k]);
    const couple = [vis('brideName') ? b.brideName : '', vis('groomName') ? b.groomName : ''].filter(has);
    const firstEvt = (c.sections.ceremony.enabled && c.sections.ceremony.items[0]) || (c.sections.reception.enabled && c.sections.reception.items[0]) || {};
    const hero = couple.length ? couple : [vis('eventTitle') ? b.eventTitle : (vis('hostNames') ? b.hostNames : '')].filter(has);
    return {
      couple: couple.length > 1, names: hero, title: vis('eventTitle') ? b.eventTitle : '',
      headline: vis('headline') ? b.headline : '', hosts: vis('hostNames') ? b.hostNames : '',
      date: firstEvt.date || '', time: firstEvt.start || '', venue: firstEvt.venue || '',
      initials: hero.map((n) => String(n).trim().charAt(0).toUpperCase()).filter(Boolean).slice(0, 2)
    };
  }

  function namesHtml(info, cls) {
    if (!info.names.length) return '';
    if (info.couple) return `<h1 class="${cls}"><span>${esc(info.names[0])}</span><em class="ie-amp">&amp;</em><span>${esc(info.names[1])}</span></h1>`;
    return `<h1 class="${cls}"><span>${esc(info.names[0])}</span></h1>`;
  }
  function metaLine(info, lang) {
    const parts = [];
    if (info.date) parts.push(`<span>${esc(formatDate(info.date, null, lang))}</span>`);
    if (info.time) parts.push(`<span>${esc(formatTime(info.time))}</span>`);
    if (info.venue) parts.push(`<span>${esc(info.venue)}</span>`);
    return parts.length ? `<div class="ie-cover-meta">${parts.join('<i class="ie-dot">•</i>')}</div>` : '';
  }
  function dearLine(opts, lang) {
    const tr = lang === 'sw' ? I18N.sw : I18N.en;
    return opts.guest && has(opts.guest.name) ? `<p class="ie-dear">${tr.dear(opts.guest.name)}</p>` : '';
  }
  function coverPhoto(c, base, opts) {
    // Prevent duplicating gallery photos inside cover when the gallery section is active on the card
    if (opts && opts.mode !== 'thumb' && c.sections && c.sections.gallery && c.sections.gallery.enabled) {
      return null;
    }
    const ph = (c.sections.gallery.photos || []).find((p) => mediaSrc(p.url, base));
    return ph ? { src: mediaSrc(ph.url, base), pos: `${clamp(+ph.fx || 50, 0, 100)}% ${clamp(+ph.fy || 50, 0, 100)}%` } : null;
  }

  const COVERS = {
    floral(t, c, info, o, rnd) {
      const tr = L(c), lang = c.lang;
      if (t.variant === 'wreath') {
        const ini = info.initials.join(info.couple ? '&' : '');
        return `<header class="ie-cover">
          ${info.headline ? `<p class="ie-kicker">${esc(info.headline)}</p>` : ''}
          <div class="ie-wreath">${svgWrap(300, 300, wreath(150, 150, 112, t, rnd), 'ie-wreath-svg')}<div class="ie-wreath-ini">${esc(ini)}</div></div>
          ${namesHtml(info, 'ie-names ie-script')}${dearLine(o, lang)}${metaLine(info, lang)}
          ${info.hosts ? `<p class="ie-hosts">${esc(tr.hostedBy)} ${esc(info.hosts)}</p>` : ''}</header>`;
      }
      return `<header class="ie-cover">
        ${svgWrap(240, 170, spray(10, 160, 1.15, 0, t, rnd), 'ie-deco ie-deco-tl')}
        ${svgWrap(240, 170, spray(10, 160, 1.15, 0, t, rnd), 'ie-deco ie-deco-br')}
        ${info.headline ? `<p class="ie-kicker">${esc(info.headline)}</p>` : ''}
        ${namesHtml(info, 'ie-names ie-script')}
        ${info.couple && info.title ? `<p class="ie-subtitle">${esc(info.title)}</p>` : ''}
        ${dearLine(o, lang)}${metaLine(info, lang)}
        ${info.hosts ? `<p class="ie-hosts">${esc(tr.hostedBy)} ${esc(info.hosts)}</p>` : ''}</header>`;
    },
    editorial(t, c, info, o) {
      const tr = L(c), lang = c.lang;
      const ph = coverPhoto(c, o.assetBase, o);
      const parts = info.date ? formatDate(info.date, 'parts', lang) : null;
      return `<header class="ie-cover">
        <div class="ie-mast"><span>${esc(info.headline || tr.theInvitation)}</span><span>${parts ? esc(parts.month.toUpperCase() + ' ' + parts.year) : 'VOL. 01'}</span></div>
        ${namesHtml(info, 'ie-names')}
        ${ph ? `<figure class="ie-ed-photo"><img src="${esc(ph.src)}" alt="" style="object-position:${ph.pos}"></figure>` : '<div class="ie-ed-rule"></div>'}
        ${dearLine(o, lang)}
        <div class="ie-ed-cols">
          ${parts ? `<div><small>${esc(tr.date)}</small><strong>${esc(parts.weekday)}</strong><span>${esc(parts.day + ' ' + parts.month)}</span></div>` : ''}
          ${info.time ? `<div><small>${esc(tr.time)}</small><strong>${esc(formatTime(info.time))}</strong></div>` : ''}
          ${info.venue ? `<div><small>${esc(tr.venue)}</small><strong>${esc(info.venue)}</strong></div>` : ''}
        </div>
        ${info.hosts ? `<p class="ie-hosts">${esc(tr.presentedBy)} ${esc(info.hosts)}</p>` : ''}</header>`;
    },
    minimal(t, c, info, o) {
      const tr = L(c), lang = c.lang;
      if (t.variant === 'grid') {
        return `<header class="ie-cover"><div class="ie-grid-bar"></div>
          ${info.headline ? `<p class="ie-kicker">${esc(info.headline)}</p>` : ''}
          ${namesHtml(info, 'ie-names')}
          ${info.hosts ? `<p class="ie-hosts">${esc(info.hosts)}</p>` : ''}
          ${dearLine(o, lang)}
          <dl class="ie-grid-meta">
            ${info.date ? `<div><dt>${esc(tr.date)}</dt><dd>${esc(formatDate(info.date, null, lang))}</dd></div>` : ''}
            ${info.time ? `<div><dt>${esc(tr.time)}</dt><dd>${esc(formatTime(info.time))}</dd></div>` : ''}
            ${info.venue ? `<div><dt>${esc(tr.venue)}</dt><dd>${esc(info.venue)}</dd></div>` : ''}
          </dl></header>`;
      }
      return `<header class="ie-cover">
        ${info.headline ? `<p class="ie-kicker">${esc(info.headline)}</p>` : ''}
        ${namesHtml(info, 'ie-names')}
        <div class="ie-hair"></div>
        ${info.date ? `<p class="ie-numdate">${esc(formatDate(info.date, 'numeric', lang))}</p>` : ''}
        ${info.venue ? `<p class="ie-venue-line">${esc(info.venue)}</p>` : ''}
        ${dearLine(o, lang)}
        ${info.hosts ? `<p class="ie-hosts">${esc(info.hosts)}</p>` : ''}</header>`;
    },
    fullbleed(t, c, info, o) {
      const lang = c.lang;
      const ph = coverPhoto(c, o.assetBase, o);
      const bg = ph ? `background-image:url('${cssUrl(ph.src)}');background-position:${ph.pos};` : '';
      return `<header class="ie-cover ${ph ? 'has-photo' : 'no-photo'}" style="${bg}">
        <div class="ie-fb-shade"></div>
        <div class="ie-fb-inner">
          ${info.headline ? `<p class="ie-kicker">${esc(info.headline)}</p>` : ''}
          ${namesHtml(info, t.variant === 'bottom' ? 'ie-names ie-script' : 'ie-names')}
          ${dearLine(o, lang)}${metaLine(info, lang)}
          ${info.hosts ? `<p class="ie-hosts">${esc(info.hosts)}</p>` : ''}
        </div></header>`;
    },
    split(t, c, info, o) {
      const lang = c.lang;
      const ph = coverPhoto(c, o.assetBase, o);
      const media = ph ? `<div class="ie-split-media" style="background-image:url('${cssUrl(ph.src)}');background-position:${ph.pos}"></div>` : `<div class="ie-split-media ie-split-pattern"></div>`;
      if (t.variant === 'band') {
        return `<header class="ie-cover">${media}
          <div class="ie-split-text">
            ${info.headline ? `<p class="ie-kicker">${esc(info.headline)}</p>` : ''}
            ${namesHtml(info, 'ie-names')}
            ${info.hosts ? `<p class="ie-hosts">${esc(info.hosts)}</p>` : ''}${dearLine(o, lang)}
          </div>
          <div class="ie-band">${info.date ? `<span>${esc(formatDate(info.date, 'short', lang))}</span>` : ''}${info.time ? `<span>${esc(formatTime(info.time))}</span>` : ''}${info.venue ? `<span>${esc(info.venue)}</span>` : ''}</div></header>`;
      }
      return `<header class="ie-cover">${media}
        <div class="ie-split-text">
          ${info.headline ? `<p class="ie-kicker">${esc(info.headline)}</p>` : ''}
          ${namesHtml(info, 'ie-names')}
          ${dearLine(o, lang)}${metaLine(info, lang)}
          ${info.hosts ? `<p class="ie-hosts">${esc(info.hosts)}</p>` : ''}
        </div></header>`;
    },
    monogram(t, c, info, o, rnd) {
      const lang = c.lang;
      const ini = esc(info.initials.join(''));
      const crest = t.variant === 'laurel'
        ? svgWrap(240, 240, laurel(120, 120, 92, t.palette.accent, rnd) + `<circle cx="120" cy="120" r="70" fill="none" stroke="${t.palette.accent}" stroke-width="1.4"/><circle cx="120" cy="120" r="64" fill="none" stroke="${t.palette.accent}" stroke-width="0.6"/>`, 'ie-crest-svg')
        : svgWrap(240, 240, `<rect x="40" y="40" width="160" height="160" fill="none" stroke="${t.palette.accent}" stroke-width="1.4" transform="rotate(45 120 120)"/><rect x="52" y="52" width="136" height="136" fill="none" stroke="${t.palette.accent}" stroke-width="0.6" transform="rotate(45 120 120)"/>`, 'ie-crest-svg');
      return `<header class="ie-cover">${t.variant === 'frame' ? '<div class="ie-stepframe"></div>' : ''}
        <div class="ie-crest">${crest}<div class="ie-crest-ini">${ini}</div></div>
        ${info.headline ? `<p class="ie-kicker">${esc(info.headline)}</p>` : ''}
        ${namesHtml(info, 'ie-names')}
        <div class="ie-gold-rule"><span></span><i>◆</i><span></span></div>
        ${dearLine(o, lang)}${metaLine(info, lang)}
        ${info.hosts ? `<p class="ie-hosts">${esc(info.hosts)}</p>` : ''}</header>`;
    },
    african(t, c, info, o, rnd) {
      const lang = c.lang;
      const cols = t.pattern || [t.palette.accent, t.palette.accent2, t.palette.ink, t.palette.surface];
      const band = t.variant === 'kente' ? svgWrap(420, 36, kenteBand(420, 36, cols, rnd), 'ie-band-svg', 'none') : svgWrap(420, 30, mudcloth(420, 30, cols), 'ie-band-svg', 'none');
      return `<header class="ie-cover">${band}
        ${t.variant === 'sun' ? svgWrap(260, 120, sunburst(130, 110, 90, [t.palette.accent, t.palette.accent2]), 'ie-sun-svg') : ''}
        ${info.headline ? `<p class="ie-kicker">${esc(info.headline)}</p>` : ''}
        ${namesHtml(info, 'ie-names')}
        ${dearLine(o, lang)}${metaLine(info, lang)}
        ${info.hosts ? `<p class="ie-hosts">${esc(info.hosts)}</p>` : ''}
        ${band.replace('ie-band-svg', 'ie-band-svg ie-band-bottom')}</header>`;
    },
    geometric(t, c, info, o, rnd) {
      const lang = c.lang;
      if (t.variant === 'confetti') {
        return `<header class="ie-cover">${svgWrap(420, 520, confetti(420, 520, t.confetti || [t.palette.accent], rnd, 46), 'ie-confetti-svg', 'xMidYMid slice')}
          <div class="ie-geo-inner">
            ${info.headline ? `<p class="ie-kicker">${esc(info.headline)}</p>` : ''}
            ${namesHtml(info, 'ie-names ie-stack')}
            ${dearLine(o, lang)}${metaLine(info, lang)}
            ${info.hosts ? `<p class="ie-hosts">${esc(info.hosts)}</p>` : ''}
          </div></header>`;
      }
      return `<header class="ie-cover"><div class="ie-deco-frame"></div>
        ${svgWrap(300, 150, decoFan(150, 150, 130, t.palette.accent), 'ie-fan-svg')}
        ${info.headline ? `<p class="ie-kicker">${esc(info.headline)}</p>` : ''}
        ${namesHtml(info, 'ie-names')}
        ${dearLine(o, lang)}${metaLine(info, lang)}
        ${info.hosts ? `<p class="ie-hosts">${esc(info.hosts)}</p>` : ''}
        ${svgWrap(300, 150, decoFan(150, 150, 130, t.palette.accent), 'ie-fan-svg ie-fan-bottom')}</header>`;
    },
    traditional(t, c, info, o) {
      const tr = L(c), lang = c.lang;
      const req = info.couple ? tr.reqMarriage : tr.reqGeneral;
      return `<header class="ie-cover"><div class="ie-trad-frame">
        ${t.variant === 'arch' ? svgWrap(300, 90, `<path d="M20 90 V60 Q20 6 150 6 Q280 6 280 60 V90" fill="none" stroke="${t.palette.accent2}" stroke-width="1.6"/><path d="M34 90 V62 Q34 20 150 20 Q266 20 266 62 V90" fill="none" stroke="${t.palette.accent2}" stroke-width="0.8"/><path d="M150 26 v14 M143 33 h14" stroke="${t.palette.accent}" stroke-width="1.6"/>`, 'ie-arch-svg') : svgWrap(240, 30, flourish(120, 16, 200, t.palette.accent2), 'ie-flourish-svg')}
        ${info.hosts ? `<p class="ie-hosts">${esc(info.hosts)}</p>` : (info.headline ? `<p class="ie-kicker">${esc(info.headline)}</p>` : '')}
        <p class="ie-formal">${esc(req)}</p>
        ${namesHtml(info, 'ie-names ie-script')}
        ${dearLine(o, lang)}${metaLine(info, lang)}
        ${svgWrap(240, 30, flourish(120, 14, 200, t.palette.accent2), 'ie-flourish-svg')}
      </div></header>`;
    },
    botanical(t, c, info, o, rnd) {
      const lang = c.lang;
      if (t.variant === 'garland') {
        return `<header class="ie-cover">${svgWrap(420, 110, garland(420, t, rnd), 'ie-garland-svg', 'xMidYMin meet')}
          ${info.headline ? `<p class="ie-kicker">${esc(info.headline)}</p>` : ''}
          ${namesHtml(info, 'ie-names ie-script')}
          ${dearLine(o, lang)}${metaLine(info, lang)}
          ${info.hosts ? `<p class="ie-hosts">${esc(info.hosts)}</p>` : ''}</header>`;
      }
      return `<header class="ie-cover">${svgWrap(60, 560, vine(30, 560, t, rnd, 1), 'ie-vine-svg', 'xMidYMid slice')}
        <div class="ie-bot-inner">
          ${info.headline ? `<p class="ie-kicker">${esc(info.headline)}</p>` : ''}
          ${namesHtml(info, 'ie-names')}
          ${dearLine(o, lang)}${metaLine(info, lang)}
          ${info.hosts ? `<p class="ie-hosts">${esc(info.hosts)}</p>` : ''}
        </div></header>`;
    }
  };

  function divider(t, rnd) {
    const a = t.palette.accent, a2 = t.palette.accent2;
    switch (t.layout) {
      case 'floral': case 'botanical': return svgWrap(160, 26, leaf(70, 14, 14, -100, (t.leaves || [a])[0]) + leaf(90, 14, 14, 100, (t.leaves || [a])[1] || a) + `<circle cx="80" cy="13" r="3" fill="${a2}"/><line x1="10" y1="13" x2="58" y2="13" stroke="${a2}" stroke-width="0.8"/><line x1="102" y1="13" x2="150" y2="13" stroke="${a2}" stroke-width="0.8"/>`, 'ie-divider');
      case 'monogram': case 'traditional': return svgWrap(200, 24, flourish(100, 12, 170, a2), 'ie-divider');
      case 'african': return svgWrap(160, 16, `<path d="M0 8 l10 -6 l10 6 l10 -6 l10 6 l10 -6 l10 6 l10 -6 l10 6 l10 -6 l10 6 l10 -6 l10 6 l10 -6 l10 6 l10 -6 l10 6" fill="none" stroke="${a}" stroke-width="1.6"/>`, 'ie-divider');
      case 'geometric': return svgWrap(160, 20, t.variant === 'deco' ? `<path d="M10 10 H62 L72 2 L80 10 L88 2 L98 10 H150" fill="none" stroke="${a}" stroke-width="1"/>` : confetti(160, 20, t.confetti || [a], rnd, 9), 'ie-divider');
      default: return '';
    }
  }

  function sectionWrap(key, title, inner, t, idx, rnd, extraCls) {
    if (!inner) return '';
    const kicker = t.layout === 'editorial' ? `<span class="ie-sec-num">${String(idx).padStart(2, '0')}</span>` : '';
    const head = has(title) ? `<div class="ie-sec-head">${kicker}<h2 class="ie-sec-title">${esc(title)}</h2>${divider(t, rnd)}</div>` : '';
    return `<section class="ie-sec ie-sec-${key} ${extraCls || ''}" data-sec="${key}">${head}<div class="ie-sec-body">${inner}</div></section>`;
  }

  function mapLink(item) {
    const direct = safeLink(item.mapUrl);
    if (direct) return direct;
    const q = [item.venue, item.address].filter(has).join(', ');
    return q ? 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(q) : '';
  }
  function eventCard(item, lang) {
    const tr = lang === 'sw' ? I18N.sw : I18N.en;
    const map = mapLink(item);
    const time = [formatTime(item.start), formatTime(item.end)].filter(has).join(' – ');
    const lines = [
      has(item.title) ? `<h3 class="ie-evt-title">${esc(item.title)}</h3>` : '',
      has(item.date) ? `<p class="ie-evt-date">${esc(formatDate(item.date, null, lang))}</p>` : '',
      time ? `<p class="ie-evt-time">${esc(time)}</p>` : '',
      has(item.venue) ? `<p class="ie-evt-venue">${esc(item.venue)}</p>` : '',
      has(item.address) ? `<p class="ie-evt-addr">${nl2br(item.address)}</p>` : '',
      has(item.description) ? `<p class="ie-evt-desc">${nl2br(item.description)}</p>` : '',
      map ? `<a class="ie-btn ie-btn-ghost" href="${esc(map)}" target="_blank" rel="noopener noreferrer">${esc(tr.viewLocation)}</a>` : ''
    ].join('');
    return lines.replace(/<a[^>]*>[^<]*<\/a>/, '') === '' ? '' : `<article class="ie-evt">${lines}</article>`;
  }

  const SECTIONS = {
    basic(c) {
      const b = c.sections.basic, show = b.show || {};
      const vis = (k) => show[k] !== false && has(b[k]);
      const parents = [vis('brideParents') ? b.brideParents : '', vis('groomParents') ? b.groomParents : ''].filter(has);
      const inner = [
        vis('intro') ? `<p class="ie-intro">${nl2br(b.intro)}</p>` : '',
        parents.length ? `<div class="ie-parents">${parents.map((p) => `<p>${nl2br(p)}</p>`).join('<span class="ie-amp-sm">&amp;</span>')}</div>` : '',
        vis('hostDescription') ? `<p class="ie-hostdesc">${nl2br(b.hostDescription)}</p>` : '',
        vis('message') ? `<p class="ie-message">${nl2br(b.message)}</p>` : ''
      ].join('');
      return { title: '', inner };
    },
    family(c) {
      const s = c.sections.family, tr = L(c);
      const groups = (s.groups || []).filter((g) => has(g.label) || has(g.names) || has(g.message));
      const inner = groups.length ? `<div class="ie-families">${groups.map((g) => `<div class="ie-family">
        ${has(g.label) ? `<h3>${esc(g.label)}</h3>` : ''}${has(g.names) ? `<p class="ie-fam-names">${nl2br(g.names)}</p>` : ''}
        ${has(g.guardians) ? `<p class="ie-fam-guard">${esc(tr.guardians)}: ${esc(g.guardians)}</p>` : ''}${has(g.message) ? `<p class="ie-fam-msg">${nl2br(g.message)}</p>` : ''}</div>`).join('')}</div>` : '';
      return { title: s.title, inner };
    },
    announcement(c) {
      const s = c.sections.announcement;
      const blocks = (s.blocks || []).filter((bk) => has(String(bk.html || '').replace(/<[^>]+>/g, '')));
      const inner = blocks.map((bk) => {
        const align = ['left', 'center', 'right', 'justify'].includes(bk.align) ? bk.align : 'center';
        const size = clamp(parseInt(bk.size, 10) || 16, 12, 40);
        const color = hex(bk.color, '');
        return `<div class="ie-announce" style="text-align:${align};font-size:${size}px;${color ? 'color:' + color + ';' : ''}">${sanitizeHtml(bk.html)}</div>`;
      }).join('');
      return { title: s.title, inner };
    },
    ceremony(c) { const s = c.sections.ceremony; const cards = (s.items || []).map((it) => eventCard(it, c.lang)).join(''); return { title: s.title, inner: cards ? `<div class="ie-evts">${cards}</div>` : '' }; },
    reception(c) {
      const s = c.sections.reception;
      const cards = (s.items || []).map((it) => eventCard(it, c.lang)).join('');
      const inner = [has(s.welcome) ? `<p class="ie-message">${nl2br(s.welcome)}</p>` : '', cards ? `<div class="ie-evts">${cards}</div>` : '', has(s.details) ? `<p class="ie-evt-desc">${nl2br(s.details)}</p>` : ''].join('');
      return { title: s.title, inner };
    },
    gallery(c, t, o) {
      const s = c.sections.gallery;
      const photos = (s.photos || []).map((p) => ({ src: mediaSrc(p.url, o.assetBase), fx: clamp(+p.fx || 50, 0, 100), fy: clamp(+p.fy || 50, 0, 100), zoom: clamp(+p.zoom || 1, 1, 3), caption: p.caption || '' })).filter((p) => p.src);
      if (!photos.length) return { title: s.title, inner: '' };
      const layout = ['grid', 'masonry', 'slideshow', 'fade', 'carousel', 'full', 'polaroid'].includes(s.layout) ? s.layout : 'grid';
      const items = photos.map((p, i) => `<figure class="ie-ph${layout === 'fade' && i === 0 ? ' is-active' : ''}" data-idx="${i}"><div class="ie-ph-frame"><img src="${esc(p.src)}" alt="${esc(p.caption || 'Photo ' + (i + 1))}" loading="lazy" style="object-position:${p.fx}% ${p.fy}%;transform:scale(${p.zoom});transform-origin:${p.fx}% ${p.fy}%"></div>${has(p.caption) ? `<figcaption>${esc(p.caption)}</figcaption>` : ''}</figure>`).join('');
      const dots = (layout === 'slideshow' || layout === 'fade') && photos.length > 1 ? `<div class="ie-dots">${photos.map((_, i) => `<button type="button" class="ie-dotbtn${i ? '' : ' is-on'}" data-ie-dot="${i}" aria-label="Show photo ${i + 1}"></button>`).join('')}</div>` : '';
      return { title: s.title, inner: `<div class="ie-gal ie-gal-${layout}" data-ie-gallery="${layout}">${items}</div>${dots}` };
    },
    schedule(c) {
      const s = c.sections.schedule;
      const items = (s.items || []).filter((i) => has(i.name) || has(i.time));
      return { title: s.title, inner: items.length ? `<ol class="ie-timeline">${items.map((i) => `<li><span class="ie-tl-time">${esc(formatTime(i.time))}</span><div class="ie-tl-body"><strong>${esc(i.name)}</strong>${has(i.description) ? `<p>${nl2br(i.description)}</p>` : ''}${has(i.location) ? `<small>${esc(i.location)}</small>` : ''}</div></li>`).join('')}</ol>` : '' };
    },
    dresscode(c, t, o) {
      const s = c.sections.dresscode;
      const sw = (s.colors || []).map((x) => hex(x, '')).filter(Boolean);
      const imgs = (s.images || []).map((u) => mediaSrc(u && u.url !== undefined ? u.url : u, o.assetBase)).filter(Boolean);
      const inner = [
        has(s.styleLabel) ? `<p class="ie-dc-label">${esc(s.styleLabel)}</p>` : '',
        has(s.description) ? `<p class="ie-message">${nl2br(s.description)}</p>` : '',
        sw.length ? `<div class="ie-swatches">${sw.map((x) => `<span style="background:${x}" title="${x}"></span>`).join('')}</div>` : '',
        has(s.examples) ? `<p class="ie-dc-ex">${nl2br(s.examples)}</p>` : '',
        imgs.length ? `<div class="ie-dc-imgs">${imgs.map((u) => `<img src="${esc(u)}" alt="Dress code example" loading="lazy">`).join('')}</div>` : ''
      ].join('');
      return { title: s.title, inner };
    },
    qrpass(c, t, o) {
      const s = c.sections.qrpass || {};
      const g = o.guest || null;
      const size = clamp(parseInt(s.size, 10) || 164, 110, 220);
      const dark = hex(s.darkColor, '') || t.palette.ink || '#09090B';
      const payload = (o.passUrl && has(o.passUrl))
        ? o.passUrl
        : (g && has(g.token) ? `pass.php?token=${encodeURIComponent(g.token)}` : (o.shareUrl || 'LEULA-PREVIEW-QR'));
      const tr = L(c);
      const catBadge = (s.showCategory !== false && g && has(g.category)) ? `<span class="ie-qr-badge">${esc(g.category)} ${esc(tr.passSuffix)}</span>` : '';
      const guestName = (s.showGuestName !== false && g && has(g.name)) ? `<p class="ie-qr-guest">${esc(g.name)}</p>` : '';
      const refLine = (s.showRef !== false && g && has(g.ref)) ? `<p class="ie-qr-ref">${esc(g.ref)}</p>` : '';
      const inner = `<div class="ie-qrpass">
        ${catBadge}
        ${guestName}
        <div class="ie-qr-frame">
          <div class="ie-qr-canvas" data-ie-qr-payload="${esc(payload)}" data-ie-qr-size="${size}" data-ie-qr-dark="${esc(dark)}" style="width:${size}px;height:${size}px;"></div>
        </div>
        ${refLine}
        ${has(s.subtitle) ? `<p class="ie-qr-hint">${esc(s.subtitle)}</p>` : ''}
      </div>`;
      return { title: s.title || 'Entry QR Pass', inner };
    },
    guestbook(c, t, o) {
      const s = c.sections.guestbook;
      const inner = `${has(s.prompt) ? `<p class="ie-message">${nl2br(s.prompt)}</p>` : ''}
        <form class="ie-form" data-ie-guestbook novalidate>
          <div class="ie-field"><label class="ie-f-label">Your name *</label><input type="text" name="name" maxlength="80" required value="${o.guest && has(o.guest.name) ? esc(o.guest.name) : ''}"></div>
          <div class="ie-field"><label class="ie-f-label">Message *</label><textarea name="message" rows="3" maxlength="1000" required></textarea></div>
          ${s.askAttendance ? `<div class="ie-field"><label class="ie-f-label">Will you attend?</label><select name="attending"><option value="">Prefer not to say</option><option value="yes">Yes</option><option value="maybe">Maybe</option><option value="no">No</option></select></div>` : ''}
          <button type="submit" class="ie-btn">Sign the guestbook</button>
          <div class="ie-form-msg" role="status" aria-live="polite"></div>
        </form>
        <div class="ie-gb-list" data-ie-gb-list>${o.mode === 'live' ? '' : '<p class="ie-muted-note">Approved guest messages appear here on the published invitation.</p>'}</div>`;
      return { title: s.title, inner };
    },
    gifts(c) {
      const s = c.sections.gifts;
      const reg = safeLink(s.registryUrl);
      const cards = [
        (has(s.registryText) || reg) ? `<div class="ie-gift"><h3>Gift Registry</h3>${has(s.registryText) ? `<p>${nl2br(s.registryText)}</p>` : ''}${reg ? `<a class="ie-btn ie-btn-ghost" href="${esc(reg)}" target="_blank" rel="noopener noreferrer">Open registry</a>` : ''}</div>` : '',
        s.mobileEnabled && has(s.mobileNumber) ? `<div class="ie-gift"><h3>${esc(s.mobileProvider || 'Mobile Money')}</h3><p class="ie-gift-num">${esc(s.mobileNumber)}</p>${has(s.mobileName) ? `<p>${esc(s.mobileName)}</p>` : ''}</div>` : '',
        s.bankEnabled && has(s.bankAccountNumber) ? `<div class="ie-gift"><h3>${esc(s.bankName || 'Bank Transfer')}</h3>${has(s.bankAccountName) ? `<p>${esc(s.bankAccountName)}</p>` : ''}<p class="ie-gift-num">${esc(s.bankAccountNumber)}</p>${has(s.bankBranch) ? `<p>${esc(s.bankBranch)}</p>` : ''}</div>` : ''
      ].join('');
      const inner = [has(s.message) ? `<p class="ie-message">${nl2br(s.message)}</p>` : '', cards ? `<div class="ie-gifts">${cards}</div>` : '', has(s.instructions) ? `<p class="ie-evt-desc">${nl2br(s.instructions)}</p>` : ''].join('');
      return { title: s.title, inner };
    },
    thanks(c, t, o) {
      const s = c.sections.thanks;
      const img = mediaSrc(s.image, o.assetBase);
      const body = has(String(s.html || '').replace(/<[^>]+>/g, '')) ? `<div class="ie-announce">${sanitizeHtml(s.html)}</div>` : '';
      const inner = (body || img) ? `${img ? `<img class="ie-thanks-img" src="${esc(img)}" alt="" loading="lazy">` : ''}${body}` : '';
      return { title: s.heading, inner };
    }
  };

  function renderFooter() {
    return `<footer class="ie-footer"><p class="ie-credit">Crafted with Leula Events</p></footer>`;
  }

  function render(content, templateId, opts) {
    opts = Object.assign({ mode: 'editor', assetBase: '', guest: null, shareUrl: '', passUrl: '' }, opts || {});
    const t = TEMPLATE_MAP[templateId] || TEMPLATES[0];
    const c = normalizeContent(content);

    // Uploaded Custom Card + Guest Name + Scannable QR Code Mode
    if (opts.mode !== 'thumb' && c.customCard && c.customCard.enabled && mediaSrc(c.customCard.imageUrl, opts.assetBase)) {
      const uc = c.customCard;
      const imgSrc = mediaSrc(uc.imageUrl, opts.assetBase);
      const g = opts.guest || null;
      const x = clamp(+uc.x || 50, 5, 95);
      const y = clamp(+uc.y || 78, 5, 95);
      const qrSize = clamp(parseInt(uc.qrSize, 10) || 124, 72, 220);
      const qrColor = hex(uc.qrColor, '#09090B');
      const txtColor = hex(uc.textColor, uc.badgeStyle === 'dark' ? '#FFFFFF' : '#111827');
      const styleCls = ['glass', 'white', 'dark', 'transparent'].includes(uc.badgeStyle) ? uc.badgeStyle : 'glass';
      const payload = (opts.passUrl && has(opts.passUrl))
        ? opts.passUrl
        : (g && has(g.token) ? `pass.php?token=${encodeURIComponent(g.token)}` : (opts.shareUrl || 'LEULA-PREVIEW-QR'));
      const catBadge = (uc.showCategory !== false && g && has(g.category)) ? `<span class="ie-uc-cat">${esc(g.category)}</span>` : '';
      const guestName = (uc.showName !== false && g && has(g.name)) ? `<div class="ie-uc-name" style="color:${esc(txtColor)};">${esc(g.name)}</div>` : '';
      const refCode = (uc.showRef !== false && g && has(g.ref)) ? `<div class="ie-uc-ref" style="color:${esc(txtColor)};">${esc(g.ref)}</div>` : '';
      return `<div class="ie-root ie-mode-${opts.mode}" style="${themeVars(t, c)}">
        <div class="ie-card ie-uploaded-card">
          <img class="ie-uc-img" src="${esc(imgSrc)}" alt="Invitation Card">
          <div class="ie-uc-overlay ie-uc-${styleCls}" style="left:${x}%;top:${y}%;">
            ${catBadge}
            <div class="ie-uc-qrbox"><div class="ie-qr-canvas" data-ie-qr-payload="${esc(payload)}" data-ie-qr-size="${qrSize}" data-ie-qr-dark="${esc(qrColor)}" style="width:${qrSize}px;height:${qrSize}px;"></div></div>
            ${guestName}
            ${refCode}
          </div>
        </div>
      </div>`;
    }

    const rnd = seeded(t.id);
    const info = coverInfo(c);
    const cover = COVERS[t.layout](t, c, info, opts, rnd);
    const cls = `ie-root ie-l-${t.layout} ie-v-${t.variant} ie-t-${t.id} ie-mode-${opts.mode}`;
    if (opts.mode === 'thumb') {
      return `<div class="${cls}" style="${themeVars(t, c)}">${cover}</div>`;
    }
    let idx = 0;
    const secBlocks = [];
    c.order.forEach((k) => {
      if (k === 'guestbook' || k === 'gallery') return;
      const sec = c.sections[k];
      if (!sec || !sec.enabled || !SECTIONS[k]) return;
      const r = SECTIONS[k](c, t, opts);
      if (!r.inner) return;
      idx++;
      secBlocks.push(sectionWrap(k, r.title, r.inner, t, idx, rnd));
    });

    // Render photo gallery in EXACTLY ONE place based on gallery.placement ('top' | 'middle' | 'bottom')
    let topGalleryHtml = '';
    const galSec = c.sections.gallery;
    if (galSec && galSec.enabled && SECTIONS.gallery) {
      const galRes = SECTIONS.gallery(c, t, opts);
      if (galRes && galRes.inner) {
        const placement = ['top', 'middle', 'bottom'].includes(galSec.placement) ? galSec.placement : 'top';
        const galWrapped = sectionWrap('gallery', galRes.title, galRes.inner, t, 0, rnd, `ie-gal-pos-${placement}`);
        if (placement === 'top') {
          topGalleryHtml = galWrapped;
        } else if (placement === 'middle') {
          const midIdx = Math.ceil(secBlocks.length / 2);
          secBlocks.splice(midIdx, 0, galWrapped);
        } else {
          secBlocks.push(galWrapped);
        }
      }
    }
    const secs = secBlocks.join('');
    const tr = L(c);
    const mu = c.sections.music;
    const musicSrc = mediaSrc(mu.url, opts.assetBase);
    const music = mu.enabled && musicSrc ? `<div class="ie-music" data-ie-music-wrap><audio data-ie-audio src="${esc(musicSrc)}" preload="none" loop></audio><button type="button" class="ie-music-btn" data-ie-music aria-pressed="false" aria-label="${esc(tr.playMusic)}"><span class="ie-music-ico">♪</span><span class="ie-music-label">${esc(tr.playMusic)}</span></button></div>` : '';
    const env = c.sections.envelope;
    const showEnv = env.enabled && (opts.mode === 'live' || opts.showEnvelope);
    const envelope = showEnv ? `<div class="ie-envelope ie-env-${esc(['classic', 'pocket', 'modern'].includes(env.style) ? env.style : 'classic')}" data-ie-envelope style="--env-color:${hex(env.color, '#E9DCC9')};--env-liner:${hex(env.liner, '#B8955A')};--env-bg:${hex(env.background, '#2B2420')}">
        <div class="ie-env-stage"><div class="ie-env-back"></div><div class="ie-env-letter"><span>${esc(info.names.join(' & ') || info.title || tr.youAreInvited)}</span></div><div class="ie-env-front"></div><div class="ie-env-flap"></div><div class="ie-env-seal">${esc(env.sealText || info.initials.join(''))}</div></div>
        <button type="button" class="ie-env-open" data-ie-env-open>${esc(tr.openInvitation)}</button></div>` : '';
    return `<div class="${cls}" style="${themeVars(t, c)}">${envelope}<div class="ie-card">${topGalleryHtml}${cover}<main class="ie-sections">${secs}</main>${renderFooter(c, t, opts)}</div>${music}</div>`;
  }

  // ------------------------------------------------------------------
  // Behaviours (slideshow, music, envelope, share & guestbook)
  // ------------------------------------------------------------------
  function mount(root, cfg) {
    cfg = cfg || {};
    if (root._ieCleanup) root._ieCleanup();
    const timers = [];
    const live = cfg.mode === 'live';
    const preview = cfg.mode === 'preview';
    const content = normalizeContent(cfg.content);
    const q = (sel) => Array.from(root.querySelectorAll(sel));

    // Render scannable QR codes inside any [data-ie-qr-payload] container
    q('[data-ie-qr-payload]').forEach((box) => {
      const payload = box.dataset.ieQrPayload || '';
      const size = clamp(parseInt(box.dataset.ieQrSize, 10) || 164, 110, 220);
      const dark = box.dataset.ieQrDark || '#09090B';
      box.innerHTML = '';
      if (payload && typeof global.QRCode === 'function') {
        try {
          new global.QRCode(box, {
            text: payload,
            width: size,
            height: size,
            colorDark: dark,
            colorLight: '#FFFFFF',
            correctLevel: (global.QRCode.CorrectLevel && global.QRCode.CorrectLevel.M) || 0
          });
        } catch (e) { /* ignore QR render error */ }
      }
    });

    // Slideshow: scroll-snap track + dots (+ autoplay outside the editor)
    q('[data-ie-gallery="slideshow"]').forEach((track) => {
      const dots = Array.from(track.parentNode.querySelectorAll('[data-ie-dot]'));
      const go = (i) => { const w = track.clientWidth; track.scrollTo({ left: i * w, behavior: 'smooth' }); };
      dots.forEach((d) => d.addEventListener('click', () => go(+d.dataset.ieDot)));
      track.addEventListener('scroll', () => {
        const i = Math.round(track.scrollLeft / Math.max(1, track.clientWidth));
        dots.forEach((d, k) => d.classList.toggle('is-on', k === i));
      }, { passive: true });
      if ((live || preview) && dots.length > 1) {
        timers.push(setInterval(() => {
          const i = Math.round(track.scrollLeft / Math.max(1, track.clientWidth));
          go((i + 1) % dots.length);
        }, 4500));
      }
    });

    // Fade gallery: smooth crossfade between stacked photos + dots
    q('[data-ie-gallery="fade"]').forEach((wrap) => {
      const slides = Array.from(wrap.querySelectorAll('.ie-ph'));
      const dots = Array.from(wrap.parentNode.querySelectorAll('[data-ie-dot]'));
      if (slides.length <= 1) return;
      let cur = 0;
      const show = (nextIdx) => {
        cur = ((nextIdx % slides.length) + slides.length) % slides.length;
        slides.forEach((el, k) => el.classList.toggle('is-active', k === cur));
        dots.forEach((d, k) => d.classList.toggle('is-on', k === cur));
      };
      dots.forEach((d) => d.addEventListener('click', () => show(+d.dataset.ieDot)));
      timers.push(setInterval(() => show(cur + 1), 3800));
    });

    // Music — UI reflects the real audio state only
    const audio = root.querySelector('[data-ie-audio]');
    const mBtn = root.querySelector('[data-ie-music]');
    const tryPlay = () => audio && audio.play().catch(() => { if (mBtn) mBtn.classList.add('needs-tap'); });
    if (audio && mBtn) {
      audio.volume = clamp(+content.sections.music.volume || 0.6, 0, 1);
      const sync = () => {
        const playing = !audio.paused;
        mBtn.setAttribute('aria-pressed', playing ? 'true' : 'false');
        mBtn.classList.toggle('is-playing', playing);
        mBtn.querySelector('.ie-music-label').textContent = playing ? 'Pause music' : 'Play music';
        mBtn.setAttribute('aria-label', playing ? 'Pause background music' : 'Play background music');
        if (playing) mBtn.classList.remove('needs-tap');
      };
      audio.addEventListener('play', sync); audio.addEventListener('pause', sync); audio.addEventListener('ended', sync);
      mBtn.addEventListener('click', () => { if (audio.paused) tryPlay(); else audio.pause(); });
      const env = root.querySelector('[data-ie-envelope]');
      if ((live || preview) && content.sections.music.autoplay && !env) tryPlay();
    }

    // Envelope opening
    const envEl = root.querySelector('[data-ie-envelope]');
    if (envEl) {
      const openBtn = envEl.querySelector('[data-ie-env-open]');
      const reduce = typeof matchMedia !== 'undefined' && matchMedia('(prefers-reduced-motion: reduce)').matches;
      const open = () => {
        envEl.classList.add('is-opening');
        if (audio && content.sections.music.autoplay) tryPlay(); // user gesture: allowed by browsers
        timers.push(setTimeout(() => { envEl.classList.add('is-open'); }, reduce ? 0 : 1500));
      };
      openBtn.addEventListener('click', open);
      envEl.querySelector('.ie-env-stage').addEventListener('click', open);
    }

    // Copy & native share
    q('[data-ie-copy]').forEach((b) => b.addEventListener('click', () => {
      const url = b.dataset.ieCopy;
      const done = () => { const old = b.textContent; b.textContent = 'Link copied ✓'; setTimeout(() => { b.textContent = old; }, 1800); };
      if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(url).then(done).catch(() => fallbackCopy(url) && done());
      else if (fallbackCopy(url)) done();
    }));
    q('[data-ie-share]').forEach((b) => {
      if (!navigator.share) { b.style.display = 'none'; return; }
      b.addEventListener('click', () => navigator.share({ title: document.title, text: b.dataset.ieShareText, url: b.dataset.ieShare }).catch(() => {}));
    });

    // Guestbook
    q('[data-ie-guestbook]').forEach((form) => {
      const list = root.querySelector('[data-ie-gb-list]');
      const load = () => {
        if (!live || !list) return;
        fetch(cfg.api + '?action=guestbook_list&slug=' + encodeURIComponent(cfg.slug), { credentials: 'same-origin' })
          .then((r) => r.json()).then((d) => {
            if (!d.success) return;
            list.innerHTML = d.messages.length ? d.messages.map((m) => `<blockquote class="ie-gb-item"><p>${nl2br(m.message)}</p><cite>— ${esc(m.author_name)}</cite></blockquote>`).join('') : '<p class="ie-muted-note">Be the first to leave a message.</p>';
          }).catch(() => {});
      };
      load();
      form.addEventListener('submit', (e) => {
        e.preventDefault();
        const msg = form.querySelector('.ie-form-msg');
        if (!live) { setMsg(msg, 'Preview only — guestbook messages are posted on the published invitation.', 'info'); return; }
        const fd = new FormData(form);
        if (!String(fd.get('name') || '').trim() || !String(fd.get('message') || '').trim()) { setMsg(msg, 'Please enter your name and a message.', 'error'); return; }
        submit(form, msg, cfg.api + '?action=guestbook_post', { slug: cfg.slug, token: cfg.guestToken || '', name: fd.get('name'), message: fd.get('message'), attending: fd.get('attending') || '' }, (d) => {
          setMsg(msg, d.message, 'ok');
          form.querySelector('textarea[name="message"]').value = '';
          load();
        });
      });
    });

    function submit(form, msg, url, payload, onOk) {
      const btn = form.querySelector('button[type="submit"]');
      btn.disabled = true; const label = btn.textContent; btn.textContent = 'Sending…';
      setMsg(msg, '', '');
      fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) })
        .then((r) => r.json().catch(() => ({ success: false, error: 'Unexpected server response.' })))
        .then((d) => { if (d.success) onOk(d); else setMsg(msg, d.error || 'Something went wrong. Please try again.', 'error'); })
        .catch(() => setMsg(msg, 'Network error — please check your connection and try again.', 'error'))
        .finally(() => { btn.disabled = false; btn.textContent = label; });
    }

    root._ieCleanup = () => {
      timers.forEach((id) => { clearInterval(id); clearTimeout(id); });
      if (audio) { try { audio.pause(); } catch (e) { /* ignore */ } }
      root._ieCleanup = null;
    };
    return root._ieCleanup;
  }
  function setMsg(el, text, kind) {
    if (!el) return;
    el.textContent = text;
    el.className = 'ie-form-msg' + (kind ? ' is-' + kind : '');
  }
  function fallbackCopy(text) {
    try {
      const ta = document.createElement('textarea');
      ta.value = text; ta.setAttribute('readonly', ''); ta.style.position = 'fixed'; ta.style.opacity = '0';
      document.body.appendChild(ta); ta.select();
      const ok = document.execCommand('copy');
      document.body.removeChild(ta);
      return ok;
    } catch (e) { return false; }
  }

  global.InviteEngine = {
    TEMPLATES, TEMPLATE_MAP, CATEGORIES, STYLES, FONTS, FONT_HREF, SECTION_META, DEFAULT_ORDER, COUPLE_TYPES, I18N,
    render, mount, defaultContent, normalizeContent, contentFromEvent, sampleContent, detectType, applyLanguage,
    esc, sanitizeHtml, formatDate, formatTime, uid
  };
})(typeof window !== 'undefined' ? window : globalThis);
