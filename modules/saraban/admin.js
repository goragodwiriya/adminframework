/**
 * modules/saraban/admin.js
 *
 * ระบบสารบรรณ (เฟส 1: เอกสารส่วนตัว)
 *
 * - route ของโมดูล
 * - sarabanOverview / sarabanChooser : หน้าเอกสารของฉัน และหน้าเลือกแบบ
 * - sarabanEditor   : หน้าร่างหนังสือ — สร้างช่องกรอกจากนิยามแบบที่ API ส่งมา
 *                     แล้ววาดตัวอย่าง A4 จาก "บล็อก" ชุดเดียวกับที่ใช้สร้าง Word/PDF
 * - sarabanTemplates: คลังต้นแบบข้อความ (ใช้ ปักหมุด คัดลอก แชร์ ลบ)
 * - sarabanNumbers  : ทะเบียนเลข (ดู กรองตามทะเบียนและปี ยกเลิกเลขพร้อมเหตุผล)
 * - sarabanSettings : ข้อมูลหน่วยงาน ผู้ลงนาม สมุดผู้รับ ตราครุฑ และความพร้อมของตัวแปลง PDF
 *
 * ข้อความที่ผู้ใช้พิมพ์ไม่เคยผ่าน innerHTML — ใส่ด้วย textContent ทุกจุด
 */

EventManager.on('router:initialized', () => {
  RouterManager.register('/saraban', {
    template: 'saraban/index.html',
    title: 'เอกสารของฉัน',
    requireAuth: true
  });
  RouterManager.register('/saraban-new', {
    template: 'saraban/new.html',
    title: 'ร่างหนังสือใหม่',
    requireAuth: true,
    menuPath: '/saraban-new'
  });
  RouterManager.register('/saraban-edit', {
    template: 'saraban/editor.html',
    title: 'ร่างหนังสือ',
    requireAuth: true,
    menuPath: '/saraban',
    // ออกจากหน้าโดยยังไม่บันทึก → ถามก่อน
    beforeLeave: () => (window.sarabanEditorState && window.sarabanEditorState.dirty
      ? window.confirm('มีข้อความที่ยังไม่ได้บันทึก ต้องการออกจากหน้านี้หรือไม่')
      : true)
  });
  RouterManager.register('/saraban-templates', {
    template: 'saraban/templates.html',
    title: 'คลังต้นแบบ',
    requireAuth: true
  });
  RouterManager.register('/saraban-numbers', {
    template: 'saraban/numbers.html',
    title: 'ทะเบียนเลข',
    requireAuth: true
  });
  RouterManager.register('/saraban-settings', {
    template: 'saraban/settings.html',
    title: 'ตั้งค่าสารบรรณ',
    requireAuth: true
  });
});

/* ------------------------------------------------------------------ */
/* เครื่องมือร่วม                                                       */
/* ------------------------------------------------------------------ */

/**
 * แกะคำตอบของ ApiService ให้เหลือ {ok, message, data}
 *
 * @param {*} response
 * @returns {{ok: boolean, message: string, data: *, errors: Object}}
 */
function sarabanUnwrap(response) {
  const payload = response && typeof response.data === 'object' && response.data !== null ? response.data : null;
  const ok = Boolean(response && response.success) && (!payload || payload.success !== false);
  return {
    ok,
    message: (payload && (payload.message || payload.error)) || (response && response.statusText) || '',
    data: payload && payload.data !== undefined ? payload.data : null,
    errors: payload && payload.errors && typeof payload.errors === 'object' ? payload.errors : {}
  };
}

/**
 * GET ที่ไม่ใช้ cache (ข้อมูลเอกสารเปลี่ยนได้ตลอด)
 *
 * @param {string} url
 * @param {Object} params
 * @returns {Promise<{ok: boolean, message: string, data: *}>}
 */
async function sarabanGet(url, params = {}) {
  try {
    const response = await ApiService.get(url, {...params, _ts: Date.now()}, {cache: {enabled: false}});
    return sarabanUnwrap(response);
  } catch (error) {
    return sarabanUnwrap(error && error.response ? error.response : null);
  }
}

/**
 * POST ผ่าน ApiService (แนบ CSRF ให้เอง)
 *
 * @param {string} url
 * @param {*} data
 * @returns {Promise<{ok: boolean, message: string, data: *}>}
 */
async function sarabanPost(url, data) {
  try {
    return sarabanUnwrap(await ApiService.post(url, data));
  } catch (error) {
    return sarabanUnwrap(error && error.response ? error.response : null);
  }
}

/**
 * สร้าง element พร้อมคลาสและข้อความ (ข้อความผ่าน textContent เสมอ)
 *
 * @param {string} tag
 * @param {string} [className]
 * @param {string} [text]
 * @returns {HTMLElement}
 */
function sarabanEl(tag, className, text) {
  const el = document.createElement(tag);
  if (className) el.className = className;
  if (text !== undefined && text !== null) el.textContent = text;
  return el;
}

/**
 * @param {HTMLElement} root
 * @returns {Object<string, HTMLElement>}
 */
function sarabanRefs(root) {
  const refs = {};
  root.querySelectorAll('[data-ref]').forEach((el) => {
    refs[el.dataset.ref] = el;
  });
  return refs;
}

/**
 * แสดงรายการข้อความแจ้ง (ว่าง = ซ่อน)
 *
 * @param {HTMLElement} list
 * @param {string[]} messages
 */
function sarabanNotices(list, messages) {
  if (!list) return;
  list.replaceChildren(...messages.map((text) => sarabanEl('li', 'icon-warning', text)));
  list.hidden = messages.length === 0;
}

/**
 * การ์ดเลือกแบบหนังสือ
 *
 * @param {HTMLElement} container
 * @param {Array} forms
 */
function sarabanChoiceCards(container, forms) {
  container.replaceChildren(...forms.map((form) => {
    const card = sarabanEl('a', 'saraban-choice ' + form.icon);
    card.href = '/saraban-edit?type=' + encodeURIComponent(form.type);
    card.appendChild(sarabanEl('strong', '', form.label));
    card.appendChild(sarabanEl('span', 'saraban-choice-code', form.code ? 'แบบที่ ' + form.code : 'ข้อ ' + form.clause));
    card.appendChild(sarabanEl('span', '', form.description));
    if (form.count) {
      card.appendChild(sarabanEl('span', 'saraban-choice-count', 'มีแล้ว ' + form.count + ' ฉบับ'));
    }
    return card;
  }));
}

/* ------------------------------------------------------------------ */
/* หน้าเอกสารของฉัน และหน้าเลือกแบบ                                   */
/* ------------------------------------------------------------------ */

window.sarabanOverview = function (element) {
  const refs = sarabanRefs(element);
  sarabanGet('api/saraban/document/summary').then((result) => {
    if (!result.ok || !result.data) {
      sarabanNotices(refs.notices, [result.message || 'โหลดข้อมูลไม่สำเร็จ']);
      return;
    }
    sarabanNotices(refs.notices, result.data.notices.map((item) => item.text));
    refs.start.hidden = !result.data.empty;
    // มีเอกสารแล้วไม่ต้องโชว์การ์ดใหญ่ซ้ำกับปุ่ม "ร่างหนังสือใหม่"
    if (result.data.empty) {
      sarabanChoiceCards(refs.choices, result.data.forms);
    } else {
      refs.choices.replaceChildren();
    }
  });
};

window.sarabanChooser = function (element) {
  const refs = sarabanRefs(element);
  sarabanGet('api/saraban/document/summary').then((result) => {
    if (!result.ok || !result.data) {
      sarabanNotices(refs.notices, [result.message || 'โหลดข้อมูลไม่สำเร็จ']);
      return;
    }
    sarabanNotices(refs.notices, result.data.notices.map((item) => item.text));
    sarabanChoiceCards(refs.choices, result.data.forms);
  });
  // ต้นแบบที่ปักหมุดไว้ เป็นทางลัดเหนือการ์ดเลือกแบบ
  sarabanGet('api/saraban/templates', {pinned: 1}).then((result) => {
    const list = result.ok && result.data ? result.data.templates : [];
    refs.pinned.hidden = list.length === 0;
    refs.pinnedList.replaceChildren(...list.map((item) => {
      const card = sarabanEl('a', 'saraban-choice icon-pin');
      card.href = sarabanTemplateUrl(item);
      card.appendChild(sarabanEl('strong', '', item.name));
      card.appendChild(sarabanEl('span', 'saraban-choice-code', item.type_label));
      if (item.subject) card.appendChild(sarabanEl('span', '', item.subject));
      return card;
    }));
  });
};

/**
 * ลิงก์เริ่มร่างจากต้นแบบ
 *
 * @param {{type: string, key: string}} item
 * @returns {string}
 */
function sarabanTemplateUrl(item) {
  return '/saraban-edit?type=' + encodeURIComponent(item.type) + '&template=' + encodeURIComponent(item.key);
}

/**
 * ข้อความแจ้งว่าระบบล้างอะไรไปก่อนแชร์
 *
 * @param {Array<{kind: string, text: string}>} scrubbed
 * @returns {string}
 */
function sarabanScrubMessage(scrubbed) {
  if (!scrubbed || !scrubbed.length) return 'ไม่พบเลขที่ วันที่ หรือข้อมูลบุคคลในเนื้อความ กรุณาตรวจข้อความอีกครั้งก่อนให้ผู้อื่นใช้';
  const kinds = [...new Set(scrubbed.map((item) => item.kind))];
  return 'ก่อนแชร์ ระบบเปลี่ยน ' + kinds.join(' ') + ' ในเนื้อความเป็น "……" รวม ' + scrubbed.length + ' จุด';
}

/* ------------------------------------------------------------------ */
/* คลังต้นแบบ                                                           */
/* ------------------------------------------------------------------ */

window.sarabanNumbers = function (element) {
  const refs = sarabanRefs(element);
  const state = {loaded: false};

  const render = (data) => {
    const rows = data.numbers;
    if (!rows.length) {
      refs.list.replaceChildren(sarabanEl('p', 'saraban-empty', 'ยังไม่มีเลขในทะเบียนนี้'));
      return;
    }
    const table = sarabanEl('table', 'saraban-number-table');
    const head = sarabanEl('tr');
    const columns = ['ทะเบียน', 'เลขที่', 'เรื่อง', 'ผู้ขอ', 'วันที่ออก', 'สถานะ'];
    if (data.canModerate || rows.some((row) => row.status === 'used')) columns.push('');
    columns.forEach((text) => head.appendChild(sarabanEl('th', '', text)));
    table.appendChild(head);
    rows.forEach((row) => {
      const tr = sarabanEl('tr', row.status === 'cancelled' ? 'is-cancelled' : '');
      tr.appendChild(sarabanEl('td', '', row.register_label + ' ' + row.year));
      tr.appendChild(sarabanEl('td', '', row.doc_no));
      const title = sarabanEl('td');
      if (row.document_id && row.title !== null) {
        const link = sarabanEl('a', '', row.title || '(ไม่มีเรื่อง)');
        link.href = '/saraban-edit?id=' + row.document_id;
        title.appendChild(link);
      } else {
        title.textContent = row.document_id ? '(ลบหนังสือแล้ว)' : '';
      }
      tr.appendChild(title);
      tr.appendChild(sarabanEl('td', '', row.owner_name));
      tr.appendChild(sarabanEl('td', '', row.created_at));
      tr.appendChild(sarabanEl('td', '', row.status === 'cancelled'
        ? 'ยกเลิก: ' + row.cancel_reason + ' (' + (row.cancelled_by_name || '') + ' ' + row.cancelled_at + ')'
        : 'ใช้แล้ว'));
      if (columns.length > 6) {
        const cell = sarabanEl('td');
        if (row.status === 'used') {
          const cancel = sarabanEl('button', 'btn btn-danger icon-ban', 'ยกเลิก');
          cancel.type = 'button';
          cancel.addEventListener('click', async () => {
            const reason = window.prompt('เหตุผลที่ยกเลิกเลข ' + row.doc_no + ' (เลขที่ยกเลิกจะไม่ถูกนำกลับมาใช้)', '');
            if (reason === null) return;
            const result = await sarabanPost('api/saraban/numbers/cancel', {number_id: row.id, reason: reason.trim()});
            if (!result.ok) {
              NotificationManager.error(result.message || 'ยกเลิกเลขไม่สำเร็จ');
              return;
            }
            NotificationManager.success(result.message || 'ยกเลิกเลขแล้ว');
            load();
          });
          cell.appendChild(cancel);
        }
        tr.appendChild(cell);
      }
      table.appendChild(tr);
    });
    refs.list.replaceChildren(table);
  };

  const load = async () => {
    const result = await sarabanGet('api/saraban/numbers', {register: refs.register.value, year: refs.year.value});
    if (!result.ok || !result.data) {
      sarabanNotices(refs.notices, [result.message || 'โหลดทะเบียนเลขไม่สำเร็จ']);
      return;
    }
    sarabanNotices(refs.notices, []);
    if (!state.loaded) {
      state.loaded = true;
      result.data.registers.forEach((item) => {
        const option = sarabanEl('option', '', item.label);
        option.value = item.key;
        refs.register.appendChild(option);
      });
      const years = result.data.years.includes(result.data.currentYear) ? result.data.years : [result.data.currentYear, ...result.data.years];
      years.forEach((year) => {
        const option = sarabanEl('option', '', String(year));
        option.value = String(year);
        refs.year.appendChild(option);
      });
      refs.scope.textContent = result.data.canModerate ? 'แสดงเลขของผู้ใช้ทุกคน' : 'แสดงเฉพาะเลขที่คุณออก';
    }
    render(result.data);
  };

  refs.register.addEventListener('change', load);
  refs.year.addEventListener('change', load);
  load();
};

window.sarabanTemplates = function (element) {
  const refs = sarabanRefs(element);
  const state = {templates: [], forms: [], canModerate: false, loaded: false};

  const act = async (url, data, done) => {
    const result = await sarabanPost(url, data);
    if (!result.ok) {
      NotificationManager.error(result.message || 'ทำรายการไม่สำเร็จ');
      return;
    }
    if (done) done(result);
    NotificationManager.success(result.message || 'เรียบร้อย');
    load();
  };

  const button = (label, icon, onClick, extra) => {
    const el = sarabanEl('button', 'btn ' + icon + (extra ? ' ' + extra : ''), label);
    el.type = 'button';
    el.addEventListener('click', onClick);
    return el;
  };

  const render = () => {
    const items = state.templates;
    if (!items.length) {
      refs.list.replaceChildren(sarabanEl('li', 'saraban-empty', 'ยังไม่มีต้นแบบของแบบหนังสือนี้'));
      return;
    }
    refs.list.replaceChildren(...items.map((item) => {
      const li = sarabanEl('li', item.pinned ? 'is-pinned' : '');
      const text = sarabanEl('div', 'saraban-directory-text');
      const title = sarabanEl('a', '', item.name);
      title.href = sarabanTemplateUrl(item);
      text.appendChild(title);
      const meta = [item.type_label];
      if (item.source === 'builtin') meta.push('ต้นแบบของระบบ');
      else if (item.own) meta.push(item.shared ? 'ของฉัน แชร์ในหน่วยงานแล้ว' : 'ของฉัน');
      else meta.push('แชร์โดย ' + (item.owner || 'ผู้ใช้อื่น'));
      text.appendChild(sarabanEl('small', '', meta.join(' · ')));
      if (item.subject) text.appendChild(sarabanEl('span', 'saraban-template-subject', item.subject));
      li.appendChild(text);

      const actions = sarabanEl('div', 'saraban-actions');
      const use = sarabanEl('a', 'btn btn-primary icon-edit', 'ใช้');
      use.href = sarabanTemplateUrl(item);
      actions.appendChild(use);
      actions.appendChild(button(item.pinned ? 'ถอนหมุด' : 'ปักหมุด', item.pinned ? 'icon-unpin' : 'icon-pin',
        () => act('api/saraban/templates/pin', {key: item.key, pinned: !item.pinned})));
      actions.appendChild(button('คัดลอก', 'icon-copy', () => act('api/saraban/templates/copy', {key: item.key})));
      if (item.own) {
        actions.appendChild(button('เปลี่ยนชื่อ', 'icon-edit', () => {
          const name = window.prompt('ชื่อต้นแบบ', item.name);
          if (name !== null && name.trim() !== '' && name.trim() !== item.name) {
            act('api/saraban/templates/update', {key: item.key, name: name.trim()});
          }
        }));
        actions.appendChild(button(item.shared ? 'เลิกแชร์' : 'แชร์ในหน่วยงาน', 'icon-share', () => {
          if (!item.shared && !window.confirm('แชร์ "' + item.name + '" ให้ผู้ใช้สารบรรณทุกคนในหน่วยงาน ระบบจะล้างเลขที่ วันที่ และข้อมูลบุคคลในเนื้อความของต้นแบบนี้ก่อน ต้องการแชร์หรือไม่')) return;
          act('api/saraban/templates/update', {key: item.key, shared: !item.shared}, (result) => {
            if (!item.shared && result.data) NotificationManager.info(sarabanScrubMessage(result.data.scrubbed));
          });
        }));
      }
      if (item.own || (item.source === 'shared' && state.canModerate)) {
        actions.appendChild(button('ลบ', 'icon-delete', () => {
          if (window.confirm('ลบต้นแบบ "' + item.name + '" หรือไม่' + (item.own ? '' : ' (ต้นแบบนี้เป็นของผู้อื่นที่แชร์ไว้)'))) {
            act('api/saraban/templates/remove', {key: item.key});
          }
        }, 'btn-danger'));
      }
      li.appendChild(actions);
      return li;
    }));
  };

  const load = async () => {
    const result = await sarabanGet('api/saraban/templates', {type: refs.type.value});
    if (!result.ok || !result.data) {
      sarabanNotices(refs.notices, [result.message || 'โหลดคลังต้นแบบไม่สำเร็จ']);
      return;
    }
    sarabanNotices(refs.notices, []);
    state.templates = result.data.templates;
    state.canModerate = result.data.canModerate;
    if (!state.loaded) {
      state.loaded = true;
      result.data.forms.forEach((form) => {
        const option = sarabanEl('option', '', form.label);
        option.value = form.type;
        refs.type.appendChild(option);
      });
    }
    render();
  };

  refs.type.addEventListener('change', load);
  load();
};

/* ------------------------------------------------------------------ */
/* ตัวอย่าง A4 จากบล็อกของ models/layout.php                           */
/* ------------------------------------------------------------------ */

const SARABAN_PX_PER_MM = 96 / 25.4;

/**
 * วาดหนังสือลงในกรอบตัวอย่าง
 *
 * @param {HTMLElement} host
 * @param {{page: Object, blocks: Array}} layout
 * @param {?{ratio: number, url: string}} garuda
 */
function sarabanRenderPreview(host, layout, garuda) {
  const page = layout.page;
  const sheet = sarabanEl('div', 'saraban-sheet');
  sheet.style.width = page.width + 'mm';
  sheet.style.padding = page.margin.top + 'mm ' + page.margin.right + 'mm ' + page.margin.bottom + 'mm ' + page.margin.left + 'mm';
  sheet.style.fontSize = page.size + 'pt';

  layout.blocks.forEach((block) => {
    const p = sarabanEl('p', 'saraban-p');
    p.style.textAlign = block.align === 'thaiDistribute' || block.align === 'both' ? 'justify' : block.align;
    const ind = block.ind || {};
    const left = (ind.left || 0);
    p.style.marginLeft = left + 'mm';
    p.style.marginRight = (ind.right || 0) + 'mm';
    if (ind.firstLine) p.style.textIndent = ind.firstLine + 'mm';
    if (ind.hanging) {
      p.style.textIndent = (-ind.hanging) + 'mm';
    }
    p.style.marginTop = (block.before || 0) + 'pt';
    if (block.line) {
      p.style.lineHeight = block.line + 'pt';
      p.style.height = block.line + 'pt';
    }
    if (block.border === 'bottom') p.classList.add('saraban-rule');
    // บล็อกว่าง = บรรทัดว่างหนึ่งบรรทัด
    if (!block.runs.length && !block.line) p.appendChild(document.createTextNode(' '));
    p._tabs = block.tabs || [];
    p._left = left;

    let target = p;
    block.runs.forEach((run) => {
      if (run.image) {
        sheet.appendChild(sarabanGaruda(run, page, garuda));
        return;
      }
      if (run.tab) {
        const tab = sarabanEl('span', 'saraban-tab');
        p.appendChild(tab);
        // ข้อความหลังแท็บรวมไว้ในกลุ่มเดียว เพื่อวัดความกว้างตอนจัดแท็บชิดขวา
        target = sarabanEl('span', 'saraban-seg');
        p.appendChild(target);
        return;
      }
      const span = sarabanEl('span', run.placeholder ? 'saraban-hole' : '', run.text);
      if (run.bold) span.style.fontWeight = 'bold';
      if (run.size) span.style.fontSize = run.size + 'pt';
      target.appendChild(span);
    });
    sheet.appendChild(p);
  });

  host.replaceChildren(sheet);
  sarabanLayoutTabs(sheet);
  sarabanFitSheet(host, sheet, page);
}

/**
 * ตราครุฑ (หรือกรอบแทนเมื่อยังไม่ได้ตั้ง)
 *
 * @param {Object} run
 * @param {Object} page
 * @param {?Object} garuda
 * @returns {HTMLElement}
 */
function sarabanGaruda(run, page, garuda) {
  const ratio = garuda ? garuda.ratio : 0.9;
  const width = run.height * ratio;
  const x = run.x === 'center' ? (page.width - width) / 2 : page.margin.left;
  let el;
  if (garuda) {
    el = document.createElement('img');
    el.src = garuda.url;
    el.alt = 'ตราครุฑ';
  } else {
    el = sarabanEl('div', 'saraban-garuda-missing', 'ครุฑ');
    el.title = 'ยังไม่ได้ตั้งตราครุฑ';
  }
  el.classList.add('saraban-garuda-img');
  el.style.left = x + 'mm';
  el.style.top = run.y + 'mm';
  el.style.height = run.height + 'mm';
  el.style.width = width + 'mm';
  return el;
}

/**
 * จัดแท็บ: วัดตำแหน่งจริงของแต่ละแท็บแล้วยืดให้ถึงตำแหน่งที่กำหนด (มม. จากขอบซ้าย)
 * ต้องทำตามลำดับ เพราะความกว้างของแท็บก่อนหน้าเลื่อนแท็บถัดไป
 *
 * @param {HTMLElement} sheet
 */
function sarabanLayoutTabs(sheet) {
  sheet.querySelectorAll('.saraban-p').forEach((p) => {
    const tabs = p.querySelectorAll('.saraban-tab');
    if (!tabs.length) return;
    const stops = (p._tabs || []).map((stop) => ({...stop, px: stop.pos * SARABAN_PX_PER_MM}));
    const rect = p.getBoundingClientRect();
    const scale = rect.width / (p.offsetWidth || 1) || 1;
    // ขอบซ้ายของพื้นที่ข้อความ (ตำแหน่งแท็บนับจากตรงนี้ ไม่ใช่จากระยะเยื้องของย่อหน้า)
    const origin = rect.left - p._left * SARABAN_PX_PER_MM * scale;
    tabs.forEach((tab) => {
      const x = (tab.getBoundingClientRect().left - origin) / scale;
      // หยุดแท็บถัดไปที่อยู่หลังตำแหน่งปัจจุบัน หรือแท็บปริยายทุก 12.7 มม.
      let stop = stops.find((item) => item.px > x + 1);
      if (!stop) {
        const step = 12.7 * SARABAN_PX_PER_MM;
        stop = {px: Math.ceil((x + 1) / step) * step, align: 'left', leader: 'none'};
      }
      let width = stop.px - x;
      if (stop.align === 'right') {
        const seg = tab.nextElementSibling;
        width -= seg ? seg.getBoundingClientRect().width / scale : 0;
      }
      tab.style.width = Math.max(width, 2) + 'px';
      if (stop.leader === 'dot') tab.classList.add('saraban-dots');
    });
  });
}

/**
 * ย่อแผ่นกระดาษให้พอดีความกว้างของกรอบ และขีดเส้นขอบหน้าโดยประมาณ
 *
 * @param {HTMLElement} host
 * @param {HTMLElement} sheet
 * @param {Object} page
 */
function sarabanFitSheet(host, sheet, page) {
  if (!sheet.offsetWidth) return; // กรอบถูกซ่อนอยู่ (จอแคบ) — วาดใหม่ตอนเปิดดูตัวอย่าง
  const pageHeightPx = page.height * SARABAN_PX_PER_MM;
  const pages = Math.max(1, Math.ceil(sheet.offsetHeight / pageHeightPx));
  sheet.style.height = (pages * page.height) + 'mm';
  for (let i = 1; i < pages; i++) {
    const mark = sarabanEl('div', 'saraban-pagebreak', 'ขึ้นหน้า ' + (i + 1) + ' โดยประมาณ');
    mark.style.top = (i * page.height) + 'mm';
    sheet.appendChild(mark);
  }
  const available = host.clientWidth || sheet.offsetWidth;
  const scale = Math.min(1, available / sheet.offsetWidth);
  sheet.style.transform = 'scale(' + scale + ')';
  host.style.height = (sheet.offsetHeight * scale) + 'px';
}

/* ------------------------------------------------------------------ */
/* หน้าร่างหนังสือ                                                      */
/* ------------------------------------------------------------------ */

window.sarabanEditor = function (element) {
  const refs = sarabanRefs(element);
  const query = new URLSearchParams(window.location.search);
  const state = {
    id: 0,
    type: '',
    revision: 0,
    form: null,
    salutations: {},
    closings: [],
    salutationGroups: [],
    register: null,
    number: null,
    numberKey: '',
    garuda: null,
    converterReady: false,
    data: {},
    dirty: false,
    saving: false,
    errors: [],
    warnings: [],
    layout: null,
    previewSeq: 0,
    pageIssues: []
  };
  window.sarabanEditorState = state;
  let previewTimer = null;
  let resizeTimer = null;
  const fields = {};

  const setState = (text, tone) => {
    refs.state.textContent = text;
    refs.state.dataset.tone = tone || '';
  };

  const markDirty = () => {
    state.dirty = true;
    setState('ยังไม่ได้บันทึก', 'warning');
  };

  const onBeforeUnload = (event) => {
    if (state.dirty) {
      event.preventDefault();
      event.returnValue = '';
    }
  };
  window.addEventListener('beforeunload', onBeforeUnload);

  const onResize = () => {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(() => state.layout && sarabanRenderPreview(refs.preview, state.layout, state.garuda), 150);
  };
  window.addEventListener('resize', onResize);

  /* ----- ช่องกรอก ----- */

  const fieldId = (name) => 'saraban-field-' + name;

  /* ----- ทะเบียนเลข ----- */

  const renderNumber = (input) => {
    const box = fields.doc_no_box;
    if (!box) return;
    const number = state.number;
    input.readOnly = Boolean(number);
    if (number) {
      const text = sarabanEl('span', 'saraban-number-text', 'เลขจาก' + number.register_label + ' ปี ' + number.year + ' ออกเมื่อ ' + number.created_at);
      const cancel = sarabanEl('button', 'btn btn-danger icon-ban', 'ยกเลิกเลข');
      cancel.type = 'button';
      cancel.addEventListener('click', () => cancelNumber(input));
      box.replaceChildren(text, cancel);
    } else {
      const issue = sarabanEl('button', 'btn icon-number', 'ออกเลขจากทะเบียน');
      issue.type = 'button';
      issue.addEventListener('click', () => issueNumber(input, issue));
      const hint = sarabanEl('span', 'saraban-hint', state.register === 'order'
        ? 'ระบบนับเลขคำสั่งแยกตามส่วนราชการและปี พ.ศ.'
        : 'พิมพ์รหัสหน่วยงานในช่องนี้ก่อน เช่น นร 0105/ ระบบนับเลขแยกตามรหัสหน่วยงานและปี พ.ศ.');
      box.replaceChildren(issue, hint);
    }
  };

  const issueNumber = async (input, button) => {
    if (state.dirty || state.id === 0) {
      if (!(await save())) return;
    }
    // รหัสคำขอคงไว้จนกว่าจะได้คำตอบ กดซ้ำหลังเครือข่ายขาดจึงได้เลขเดิม
    if (!state.numberKey) {
      state.numberKey = window.crypto && window.crypto.randomUUID ? window.crypto.randomUUID() : String(Date.now()) + '-' + Math.random().toString(16).slice(2);
    }
    button.disabled = true;
    const result = await sarabanPost('api/saraban/numbers/issue', {id: state.id, request_key: state.numberKey});
    button.disabled = false;
    if (!result.ok || !result.data) {
      NotificationManager.error(result.message || 'ออกเลขไม่สำเร็จ ลองกดอีกครั้งได้ ระบบจะไม่ออกเลขซ้ำ');
      return;
    }
    state.numberKey = '';
    state.number = result.data.number;
    state.data.doc_no = result.data.doc_no;
    if (result.data.revision) state.revision = result.data.revision;
    input.value = result.data.doc_no;
    renderNumber(input);
    NotificationManager.success(result.message || 'ออกเลขแล้ว');
    requestPreview();
  };

  const cancelNumber = async (input) => {
    const number = state.number;
    const reason = window.prompt('เหตุผลที่ยกเลิกเลข ' + number.doc_no + ' (เลขที่ยกเลิกจะไม่ถูกนำกลับมาใช้)', '');
    if (reason === null) return;
    if (reason.trim().length < 3) {
      NotificationManager.error('กรุณาระบุเหตุผลที่ยกเลิกเลข');
      return;
    }
    const result = await sarabanPost('api/saraban/numbers/cancel', {number_id: number.id, reason: reason.trim()});
    if (!result.ok || !result.data) {
      NotificationManager.error(result.message || 'ยกเลิกเลขไม่สำเร็จ');
      return;
    }
    state.number = null;
    if (result.data.revision) {
      state.revision = result.data.revision;
      state.data.doc_no = result.data.doc_no;
      input.value = result.data.doc_no;
    }
    renderNumber(input);
    NotificationManager.success(result.message || 'ยกเลิกเลขแล้ว');
    requestPreview();
  };

  const buildField = (def) => {
    const wrap = sarabanEl('div', 'saraban-field');
    wrap.dataset.field = def.name;
    const label = sarabanEl('label', '', def.label + (def.required ? ' *' : ''));
    label.htmlFor = fieldId(def.name);
    wrap.appendChild(label);
    let input;
    const value = state.data[def.name];

    if (def.kind === 'effective') {
      const current = value || {mode: 'now', date: ''};
      const group = sarabanEl('div', 'saraban-effective');
      const now = document.createElement('input');
      now.type = 'radio';
      now.name = 'effective_mode';
      now.value = 'now';
      now.id = fieldId(def.name);
      const nowLabel = sarabanEl('label', '', def.nowLabel || 'ตั้งแต่บัดนี้เป็นต้นไป');
      nowLabel.prepend(now);
      const dated = document.createElement('input');
      dated.type = 'radio';
      dated.name = 'effective_mode';
      dated.value = 'date';
      const datedLabel = sarabanEl('label', '', 'ตั้งแต่วันที่');
      datedLabel.prepend(dated);
      const date = document.createElement('input');
      date.type = 'date';
      date.value = current.date || '';
      date.setAttribute('aria-label', 'วันที่มีผล');
      (current.mode === 'date' ? dated : now).checked = true;
      date.disabled = current.mode !== 'date';
      const sync = () => {
        date.disabled = !dated.checked;
        state.data[def.name] = {mode: dated.checked ? 'date' : 'now', date: date.value};
        changed();
      };
      [now, dated, date].forEach((el) => el.addEventListener('change', sync));
      group.append(nowLabel, datedLabel, date);
      wrap.appendChild(group);
      fields[def.name] = {wrap, focus: () => now.focus()};
      return wrap;
    }

    if (def.kind === 'textarea') {
      input = document.createElement('textarea');
      input.rows = def.rows || 3;
    } else if (def.kind === 'select') {
      input = document.createElement('select');
      if (!def.default) {
        const blank = document.createElement('option');
        blank.value = '';
        blank.textContent = '— เลือก —';
        input.appendChild(blank);
      }
      (def.options || []).forEach((item) => {
        const option = document.createElement('option');
        option.value = item.value;
        option.textContent = item.label;
        input.appendChild(option);
      });
    } else {
      input = document.createElement('input');
      input.type = def.kind === 'date' ? 'date' : 'text';
      if (def.kind === 'salutation' || def.kind === 'closing') {
        const list = document.createElement('datalist');
        list.id = fieldId(def.name) + '-list';
        const options = def.kind === 'salutation' ? Object.keys(state.salutations) : (state.closings.length ? state.closings : Object.values(state.salutations));
        options.forEach((text) => {
          const option = document.createElement('option');
          option.value = text;
          list.appendChild(option);
        });
        wrap.appendChild(list);
        input.setAttribute('list', list.id);
      }
    }
    input.id = fieldId(def.name);
    input.name = def.name;
    input.value = typeof value === 'string' ? value : (def.default || '');
    if (def.placeholder) input.placeholder = def.placeholder;
    input.addEventListener('input', () => {
      const before = state.data[def.name];
      state.data[def.name] = input.value;
      // เปลี่ยนคำขึ้นต้น → เปลี่ยนคำลงท้ายตามคู่ ถ้าคำลงท้ายเดิมเป็นคู่ของคำขึ้นต้นเดิม (ไม่ทับที่ผู้ใช้พิมพ์เอง)
      if (def.kind === 'salutation' && fields.closing) {
        const closing = fields.closing.input;
        const pair = state.salutations[input.value];
        if (pair && (closing.value === '' || closing.value === state.salutations[before])) {
          closing.value = pair;
          state.data.closing = pair;
        }
      }
      changed();
    });
    wrap.appendChild(input);

    // ออกเลขจากทะเบียน ใต้ช่อง "ที่"
    if (def.name === 'doc_no' && state.register) {
      const box = sarabanEl('div', 'saraban-number');
      wrap.appendChild(box);
      fields.doc_no_box = box;
      renderNumber(input);
    }

    // ตารางภาคผนวก 2 ย่อ ใต้ช่องคำขึ้นต้น
    if (def.kind === 'salutation' && state.salutationGroups.length) {
      const help = sarabanEl('details', 'saraban-salutation-help');
      help.appendChild(sarabanEl('summary', '', 'คำขึ้นต้น สรรพนาม คำลงท้าย ตามฐานะผู้รับ'));
      const table = sarabanEl('table', 'saraban-salutation-table');
      const head = sarabanEl('tr');
      ['ผู้รับ', 'คำขึ้นต้น', 'สรรพนาม', 'คำลงท้าย'].forEach((text) => head.appendChild(sarabanEl('th', '', text)));
      table.appendChild(head);
      state.salutationGroups.forEach((group) => {
        const row = sarabanEl('tr');
        [group.label, group.salutation, group.pronoun, group.closing].forEach((text) => row.appendChild(sarabanEl('td', '', text)));
        table.appendChild(row);
      });
      help.appendChild(table);
      help.appendChild(sarabanEl('p', 'saraban-hint', 'พระบรมวงศานุวงศ์และสมเด็จพระสังฆราชใช้ราชาศัพท์ ระบบยังไม่ตรวจกลุ่มนี้ กรุณาตรวจกับภาคผนวก 2 เอง'));
      wrap.appendChild(help);
    }

    if (def.starters && def.starters.length) {
      const starters = sarabanEl('div', 'saraban-starters');
      starters.appendChild(sarabanEl('span', '', 'คำขึ้นต้นย่อหน้า:'));
      def.starters.forEach((text) => {
        const button = sarabanEl('button', 'saraban-starter', text);
        button.type = 'button';
        button.addEventListener('click', () => {
          const current = input.value.replace(/\s+$/, '');
          input.value = current === '' ? text + ' ' : current + '\n' + text + ' ';
          state.data[def.name] = input.value;
          input.focus();
          input.setSelectionRange(input.value.length, input.value.length);
          changed();
        });
        starters.appendChild(button);
      });
      wrap.appendChild(starters);
    }
    if (def.hint) wrap.appendChild(sarabanEl('small', 'saraban-hint', def.hint));
    wrap.appendChild(sarabanEl('small', 'saraban-field-message'));
    fields[def.name] = {wrap, input, focus: () => input.focus()};
    return wrap;
  };

  /* ----- เลือกจากรายชื่อของหน่วยงาน ----- */

  const attachDirectory = () => {
    sarabanGet('api/saraban/org').then((result) => {
      if (!result.ok || !result.data) return;
      const org = result.data;
      // ผู้ลงนาม (รายงานการประชุมลงชื่อผู้จดรายงาน จึงไม่ใช้รายชื่อนี้)
      if (fields.signer_name && fields.signer_name.input && state.type !== 'minutes' && org.signers.length) {
        const wrap = sarabanEl('div', 'saraban-field saraban-picker');
        const label = sarabanEl('label', '', 'เลือกจากรายชื่อผู้ลงนาม');
        const select = document.createElement('select');
        label.htmlFor = select.id = fieldId('signer-picker');
        const blank = document.createElement('option');
        blank.value = '';
        blank.textContent = '— เลือกเพื่อเติมชื่อและตำแหน่ง —';
        select.appendChild(blank);
        org.signers.forEach((item) => {
          const option = document.createElement('option');
          option.value = String(item.id);
          option.textContent = item.name + ' — ' + item.lines.split('\n').join(' ') + (item.period ? ' (' + item.period + ')' : '');
          select.appendChild(option);
        });
        select.addEventListener('change', () => {
          const item = org.signers.find((entry) => String(entry.id) === select.value);
          if (!item) return;
          fields.signer_name.input.value = state.data.signer_name = item.name;
          if (fields.signer_position && fields.signer_position.input) {
            fields.signer_position.input.value = state.data.signer_position = item.lines;
          }
          changed();
        });
        wrap.append(label, select);
        fields.signer_name.wrap.before(wrap);
      }
      // สมุดผู้รับ: เลือกชื่อแล้วใส่คำขึ้นต้นให้
      if (fields.recipient && fields.recipient.input && org.recipients.length) {
        const list = document.createElement('datalist');
        list.id = fieldId('recipient') + '-list';
        org.recipients.forEach((item) => {
          const option = document.createElement('option');
          option.value = item.name;
          list.appendChild(option);
        });
        fields.recipient.wrap.appendChild(list);
        fields.recipient.input.setAttribute('list', list.id);
        fields.recipient.input.addEventListener('input', () => {
          const item = org.recipients.find((entry) => entry.name === fields.recipient.input.value);
          const salutation = fields.salutation && fields.salutation.input;
          if (item && salutation && salutation.value !== item.salutation) {
            salutation.value = item.salutation;
            salutation.dispatchEvent(new Event('input'));
          }
        });
      }
    });
  };

  const buildForm = () => {
    const groups = state.form.fields.map((group) => {
      const fieldset = sarabanEl('fieldset', 'saraban-group');
      fieldset.appendChild(sarabanEl('legend', '', group.title));
      group.fields.forEach((def) => fieldset.appendChild(buildField(def)));
      return fieldset;
    });
    refs.form.replaceChildren(...groups);
  };

  /* ----- ตรวจข้อมูล และตัวอย่าง ----- */

  const showChecks = () => {
    Object.values(fields).forEach((field) => {
      field.wrap.classList.remove('is-error', 'is-warning');
      const message = field.wrap.querySelector('.saraban-field-message');
      if (message) message.textContent = '';
    });
    const items = [];
    const add = (item, tone) => {
      const field = fields[item.field];
      if (field && tone !== 'info') {
        field.wrap.classList.add(tone === 'error' ? 'is-error' : 'is-warning');
        const message = field.wrap.querySelector('.saraban-field-message');
        if (message && !message.textContent) message.textContent = item.message;
      }
      const li = sarabanEl('li', 'saraban-check-' + tone);
      const button = sarabanEl('button', '', item.message);
      button.type = 'button';
      button.addEventListener('click', () => {
        if (field) {
          showPane('form');
          field.wrap.scrollIntoView({block: 'center', behavior: 'smooth'});
          field.focus();
        }
      });
      li.appendChild(button);
      items.push(li);
    };
    state.errors.forEach((item) => add(item, 'error'));
    state.warnings.forEach((item) => add(item, 'warning'));
    // ผลตรวจหน้าจาก PDF (ล้างทุกครั้งที่แก้ข้อมูล เพราะจุดตัดหน้าเปลี่ยน)
    state.pageIssues.forEach((item) => add(item, item.level === 'warning' ? 'warning' : 'info'));
    refs.checks.replaceChildren(...items);
    refs.checks.hidden = items.length === 0;
  };

  const requestPreview = async () => {
    const seq = ++state.previewSeq;
    const result = await sarabanPost('api/saraban/document/preview', {type: state.type, data: state.data});
    if (seq !== state.previewSeq) return; // มีคำขอใหม่กว่าแล้ว
    if (!result.ok || !result.data) {
      sarabanNotices(refs.notices, [result.message || 'สร้างตัวอย่างไม่สำเร็จ']);
      return;
    }
    state.layout = result.data.layout;
    state.errors = result.data.errors;
    state.warnings = result.data.warnings;
    sarabanRenderPreview(refs.preview, state.layout, state.garuda);
    showChecks();
  };

  const changed = () => {
    markDirty();
    state.pageIssues = [];
    clearTimeout(previewTimer);
    previewTimer = setTimeout(requestPreview, 400);
  };

  /* ----- บันทึก / ส่งออก ----- */

  const setBusy = (busy) => {
    state.saving = busy;
    refs.save.disabled = busy;
    refs.docx.disabled = busy;
    refs.pdf.disabled = busy || !state.converterReady;
    refs.pageCheck.disabled = busy || !state.converterReady;
    refs.saveTemplate.disabled = busy;
  };

  /**
   * @param {boolean} asNew บันทึกเป็นฉบับใหม่ (ใช้หลังบันทึกชนกัน)
   * @returns {Promise<boolean>}
   */
  const save = async (asNew = false) => {
    if (state.saving) return false;
    setBusy(true);
    setState('กำลังบันทึก…', '');
    const result = await sarabanPost('api/saraban/document/save', {
      id: asNew ? 0 : state.id,
      type: state.type,
      revision: asNew ? 0 : state.revision,
      data: state.data
    });
    setBusy(false);
    if (!result.ok || !result.data) {
      setState('บันทึกไม่สำเร็จ', 'error');
      NotificationManager.error(result.message || 'บันทึกไม่สำเร็จ');
      return false;
    }
    if (result.data.status === 'conflict') {
      setState('ยังไม่ได้บันทึก', 'error');
      refs.conflict.hidden = false;
      refs.conflict.scrollIntoView({block: 'start', behavior: 'smooth'});
      return false;
    }
    refs.conflict.hidden = true;
    const wasNew = state.id === 0;
    state.id = result.data.id;
    state.revision = result.data.revision;
    state.errors = result.data.errors;
    state.warnings = result.data.warnings;
    state.dirty = false;
    showChecks();
    setState('บันทึกแล้ว ' + new Date().toLocaleTimeString('th-TH', {hour: '2-digit', minute: '2-digit'}), 'success');
    if (wasNew || asNew) {
      // ให้ลิงก์ของหน้าชี้ฉบับที่บันทึกแล้ว เปิดซ้ำหรือรีเฟรชได้ไม่หาย
      const url = new URL(window.location.href);
      url.searchParams.delete('type');
      url.searchParams.delete('template');
      url.searchParams.set('id', state.id);
      window.history.replaceState(window.history.state, '', url.toString());
    }
    return true;
  };

  const exportUrl = (format) => new URL('api/saraban/export/' + format + '?id=' + state.id, document.baseURI).toString();

  const ensureExportable = async () => {
    if (state.dirty || state.id === 0) {
      if (!(await save())) return false;
    }
    if (state.errors.length) {
      showPane('preview');
      NotificationManager.error('ยังกรอกไม่ครบ ดูรายการที่ต้องแก้เหนือตัวอย่างหนังสือ');
      return false;
    }
    return true;
  };

  refs.save.addEventListener('click', () => save());
  refs.saveCopy.addEventListener('click', () => save(true));
  refs.reload.addEventListener('click', () => {
    state.dirty = false;
    window.location.reload();
  });
  refs.docx.addEventListener('click', async () => {
    if (!(await ensureExportable())) return;
    const link = document.createElement('a');
    link.href = exportUrl('docx');
    link.rel = 'noopener';
    document.body.appendChild(link);
    link.click();
    link.remove();
  });
  refs.pdf.addEventListener('click', async () => {
    // เปิดแท็บไว้ก่อนในจังหวะที่ผู้ใช้คลิก เบราว์เซอร์จึงไม่บล็อก แล้วค่อยชี้ไปที่ไฟล์หลังบันทึก
    const tab = window.open('', '_blank');
    if (!(await ensureExportable())) {
      if (tab) tab.close();
      return;
    }
    if (tab) {
      tab.opener = null;
      tab.location.href = exportUrl('pdf');
    } else {
      window.location.href = exportUrl('pdf');
    }
  });

  refs.pageCheck.addEventListener('click', async () => {
    refs.pageCheck.disabled = true;
    setState('กำลังตรวจหน้าจาก PDF…', '');
    const result = await sarabanPost('api/saraban/document/pages', {type: state.type, data: state.data});
    refs.pageCheck.disabled = state.saving || !state.converterReady;
    if (!result.ok || !result.data) {
      setState('ตรวจหน้าไม่สำเร็จ', 'error');
      NotificationManager.error(result.message || 'ตรวจหน้าไม่สำเร็จ');
      return;
    }
    const issues = result.data.issues.slice();
    if (!result.data.textChecked && result.data.pages > 1) {
      issues.push({level: 'info', field: '', message: 'เซิร์ฟเวอร์ไม่มี pdftotext จึงตรวจได้เฉพาะจำนวนหน้า ยังไม่ได้ตรวจว่ากลุ่มลงนามอยู่โดด ๆ หรือไม่'});
    }
    if (!issues.length) {
      issues.push({level: 'info', field: '', message: 'PDF มี ' + result.data.pages + ' หน้า ไม่พบปัญหาการตัดหน้า'});
    }
    state.pageIssues = issues;
    setState(state.dirty ? 'ยังไม่ได้บันทึก' : 'ตรวจหน้าแล้ว', state.dirty ? '' : 'success');
    showPane('preview');
    showChecks();
  });

  /* ----- ต้นแบบ ----- */

  const templates = {list: [], fields: []};

  const loadTemplates = async () => {
    const result = await sarabanGet('api/saraban/templates', {type: state.type});
    if (!result.ok || !result.data) return;
    templates.list = result.data.templates;
    templates.fields = result.data.contentFields;
    refs.templateSelect.replaceChildren(...templates.list.map((item) => {
      const option = sarabanEl('option', '', (item.pinned ? '★ ' : '') + item.name + (item.source === 'shared' ? ' (แชร์โดย ' + item.owner + ')' : ''));
      option.value = item.key;
      return option;
    }));
    refs.templateBar.hidden = templates.list.length === 0;
  };

  refs.applyTemplate.addEventListener('click', async () => {
    const key = refs.templateSelect.value;
    if (!key) return;
    const filled = templates.fields.some((name) => typeof state.data[name] === 'string' && state.data[name].trim() !== ''
      && !['salutation', 'closing', 'category', 'photo'].includes(name));
    if (filled && !window.confirm('ข้อความในเรื่องและเนื้อหาที่กรอกไว้จะถูกแทนที่ด้วยข้อความจากต้นแบบ ต้องการทำต่อหรือไม่')) return;
    const result = await sarabanGet('api/saraban/document', {type: state.type, template: key});
    if (!result.ok || !result.data) {
      NotificationManager.error(result.message || 'โหลดต้นแบบไม่สำเร็จ');
      return;
    }
    const source = result.data.document.data;
    templates.fields.forEach((name) => {
      if (Object.prototype.hasOwnProperty.call(state.data, name) && Object.prototype.hasOwnProperty.call(source, name)) {
        state.data[name] = source[name];
      }
    });
    buildForm();
    attachDirectory();
    changed();
    NotificationManager.success('ใส่ข้อความจากต้นแบบแล้ว เติมช่อง "……" ให้ครบก่อนส่งออก');
  });

  const showTemplateError = (message) => {
    refs.templateError.textContent = message || '';
    refs.templateError.hidden = !message;
  };

  refs.saveTemplate.addEventListener('click', () => {
    refs.templateForm.hidden = !refs.templateForm.hidden;
    if (!refs.templateForm.hidden) {
      showTemplateError('');
      if (!refs.templateName.value) refs.templateName.value = (state.data.subject || state.data.meeting || state.form.label || '').slice(0, 150);
      refs.templateShared.checked = false;
      refs.templateForm.scrollIntoView({block: 'start', behavior: 'smooth'});
      refs.templateName.focus();
    }
  });
  refs.templateCancel.addEventListener('click', () => {
    refs.templateForm.hidden = true;
  });
  refs.templateSubmit.addEventListener('click', async () => {
    const shared = refs.templateShared.checked;
    refs.templateSubmit.disabled = true;
    const result = await sarabanPost('api/saraban/templates/save', {
      id: 0,
      type: state.type,
      name: refs.templateName.value.trim(),
      data: state.data,
      shared: shared ? 1 : 0
    });
    refs.templateSubmit.disabled = false;
    if (!result.ok || !result.data) {
      showTemplateError(Object.values(result.errors)[0] || result.message || 'บันทึกต้นแบบไม่สำเร็จ');
      return;
    }
    refs.templateForm.hidden = true;
    refs.templateName.value = '';
    NotificationManager.success(result.message || 'บันทึกต้นแบบแล้ว');
    if (shared) NotificationManager.info(sarabanScrubMessage(result.data.scrubbed));
    loadTemplates();
  });

  /* ----- สลับกรอก/ตัวอย่าง บนจอแคบ ----- */

  const showPane = (pane) => {
    element.classList.toggle('show-preview', pane === 'preview');
    refs.showForm.setAttribute('aria-pressed', String(pane !== 'preview'));
    refs.showPreview.setAttribute('aria-pressed', String(pane === 'preview'));
    if (pane === 'preview' && state.layout) {
      requestAnimationFrame(() => sarabanRenderPreview(refs.preview, state.layout, state.garuda));
    }
  };
  refs.showForm.addEventListener('click', () => showPane('form'));
  refs.showPreview.addEventListener('click', () => showPane('preview'));

  /* ----- โหลด ----- */

  const params = query.get('id') ? {id: query.get('id')} : {type: query.get('type') || '', template: query.get('template') || ''};
  sarabanGet('api/saraban/document', params).then((result) => {
    if (!result.ok || !result.data) {
      refs.subtitle.textContent = result.message || 'เปิดเอกสารไม่สำเร็จ';
      sarabanNotices(refs.notices, [result.message || 'เปิดเอกสารไม่สำเร็จ']);
      return;
    }
    const doc = result.data.document;
    state.id = doc.id;
    state.type = doc.type;
    state.revision = doc.revision;
    state.data = doc.data;
    state.form = result.data.form;
    state.salutations = result.data.salutations || {};
    state.closings = result.data.closings || [];
    state.salutationGroups = result.data.salutationGroups || [];
    state.register = result.data.register || null;
    state.number = doc.number || null;
    state.garuda = result.data.garuda;
    state.converterReady = result.data.converter.ready;
    refs.title.textContent = (doc.id ? 'แก้ไข' : 'ร่าง') + state.form.label;
    refs.subtitle.textContent = (state.form.code ? 'แบบที่ ' + state.form.code + ' ' : '') + 'ตามระเบียบงานสารบรรณ ข้อ ' + state.form.clause;
    const notices = [...result.data.converter.messages];
    if (!state.garuda) notices.push('ยังไม่ได้ตั้งตราครุฑ ตัวอย่างแสดงเป็นกรอบ และไฟล์ที่ส่งออกจะไม่มีครุฑ');
    if (doc.template) notices.push('เริ่มจากต้นแบบ "' + doc.template.name + '" เติมช่อง "……" ให้ครบ และตรวจข้อความก่อนส่งออก');
    sarabanNotices(refs.notices, notices);
    refs.pdf.title = state.converterReady ? '' : 'ตัวแปลง PDF ยังไม่พร้อม';
    if (!state.converterReady) refs.pageCheck.title = 'ตัวแปลง PDF ยังไม่พร้อม';
    buildForm();
    attachDirectory();
    loadTemplates();
    setBusy(false);
    setState(doc.id ? 'บันทึกล่าสุด ' + doc.updated_at : 'ยังไม่ได้บันทึก', doc.id ? 'success' : '');
    requestPreview();
  });

  return () => {
    clearTimeout(previewTimer);
    clearTimeout(resizeTimer);
    window.removeEventListener('beforeunload', onBeforeUnload);
    window.removeEventListener('resize', onResize);
    if (window.sarabanEditorState === state) window.sarabanEditorState = null;
  };
};

/* ------------------------------------------------------------------ */
/* หน้าตั้งค่า                                                          */
/* ------------------------------------------------------------------ */

window.sarabanSettings = function (element) {
  const refs = sarabanRefs(element);

  const render = (data) => {
    if (data.garuda) {
      const img = document.createElement('img');
      img.src = data.garuda.url;
      img.alt = 'ตราครุฑที่ใช้อยู่';
      refs.garuda.replaceChildren(img);
    } else {
      refs.garuda.replaceChildren(sarabanEl('p', 'saraban-garuda-missing', 'ยังไม่ได้ตั้งตราครุฑ'));
    }
    refs.remove.hidden = !data.hasGaruda;
    refs.converter.textContent = data.converterReady ? 'พร้อม (' + data.converter + ')' : 'ไม่พร้อม';
    refs.font.textContent = data.font + (data.fontExact ? '' : ' (ฟอนต์แทน)');
    sarabanNotices(refs.messages, data.messages.map((item) => item.text));
  };

  const showError = (message) => {
    refs.error.textContent = message || '';
    refs.error.hidden = !message;
  };

  const handle = (result, success) => {
    if (!result.ok || !result.data) {
      const errors = Object.values(result.errors).filter((item) => typeof item === 'string');
      showError(errors[0] || result.message || 'ไม่สำเร็จ');
      return;
    }
    showError('');
    render(result.data);
    if (success) NotificationManager.success(success);
  };

  sarabanGet('api/saraban/settings').then((result) => handle(result));

  refs.upload.addEventListener('click', async () => {
    const file = refs.file.files[0];
    if (!file) {
      showError('กรุณาเลือกไฟล์ภาพ');
      return;
    }
    const body = new FormData();
    body.append('garuda', file);
    handle(await sarabanPost('api/saraban/settings/upload', body), 'บันทึกตราครุฑแล้ว');
    refs.file.value = '';
  });
  refs.remove.addEventListener('click', async () => {
    if (!window.confirm('ลบตราครุฑ? หนังสือที่ส่งออกหลังจากนี้จะไม่มีครุฑจนกว่าจะอัปโหลดใหม่')) return;
    handle(await sarabanPost('api/saraban/settings/remove', {}), 'ลบตราครุฑแล้ว');
  });

  /* ----- ข้อมูลหน่วยงาน ผู้ลงนาม สมุดผู้รับ ----- */

  const org = {inputs: {}, state: null};
  const PROFILE_FIELDS = [
    {name: 'agency', label: 'ชื่อส่วนราชการ', placeholder: 'เช่น สำนักงานปลัดกระทรวงทดสอบ'},
    {name: 'address', label: 'ที่ตั้ง', kind: 'textarea', hint: 'หนึ่งบรรทัดต่อหนึ่งบรรทัดในหนังสือ'},
    {name: 'code', label: 'รหัสหนังสือ', placeholder: 'เช่น นร 0105', hint: 'ฉบับใหม่ขึ้นต้นช่อง "ที่" ด้วย รหัส/ ให้'},
    {name: 'unit', label: 'ส่วนราชการเจ้าของเรื่อง (กอง ฝ่าย)', placeholder: 'เช่น กองกลาง'},
    {name: 'phone', label: 'โทร.'},
    {name: 'fax', label: 'โทรสาร'},
    {name: 'email', label: 'ไปรษณีย์อิเล็กทรอนิกส์'},
    {name: 'digits', label: 'ตัวเลขในหนังสือ (ค่าเริ่มต้น)', kind: 'select', options: [['arabic', 'เลขอารบิก (1 2 3)'], ['thai', 'เลขไทย (๑ ๒ ๓)']]},
    {name: 'signer_id', label: 'ผู้ลงนามประจำ', kind: 'select', hint: 'เติมให้ในฉบับใหม่ เปลี่ยนในแต่ละฉบับได้'}
  ];

  const orgField = (def, value, onChange) => {
    const wrap = sarabanEl('div', 'saraban-field');
    const id = 'saraban-org-' + def.name;
    const label = sarabanEl('label', '', def.label);
    label.htmlFor = id;
    wrap.appendChild(label);
    let input;
    if (def.kind === 'textarea') {
      input = document.createElement('textarea');
      input.rows = def.rows || 2;
    } else if (def.kind === 'select') {
      input = document.createElement('select');
      (def.options || []).forEach(([optionValue, text]) => {
        const option = document.createElement('option');
        option.value = optionValue;
        option.textContent = text;
        input.appendChild(option);
      });
    } else {
      input = document.createElement('input');
      input.type = def.kind === 'date' ? 'date' : 'text';
      if (def.list) input.setAttribute('list', def.list);
    }
    input.id = id;
    input.value = value === undefined || value === null ? '' : String(value);
    if (def.placeholder) input.placeholder = def.placeholder;
    if (onChange) input.addEventListener('change', onChange);
    wrap.appendChild(input);
    if (def.hint) wrap.appendChild(sarabanEl('small', 'saraban-hint', def.hint));
    return {wrap, input};
  };

  const showOrgError = (target, result) => {
    const errors = result && result.errors ? Object.values(result.errors).filter((item) => typeof item === 'string') : [];
    const message = result && !result.ok ? (errors[0] || result.message || 'ไม่สำเร็จ') : '';
    target.textContent = message;
    target.hidden = !message;
    return !message;
  };

  const renderProfile = (data) => {
    const signerOptions = [['0', '— ไม่กำหนด —']].concat(data.signers.map((item) => [String(item.id), item.name]));
    const nodes = PROFILE_FIELDS.map((def) => {
      const field = orgField(def.name === 'signer_id' ? {...def, options: signerOptions} : def, data.profile[def.name]);
      org.inputs[def.name] = field.input;
      return field.wrap;
    });
    refs.org.replaceChildren(...nodes);
  };

  const entryForm = (kind, target, entry) => {
    const error = sarabanEl('p', 'saraban-error');
    error.hidden = true;
    const inputs = {};
    const defs = kind === 'signer'
      ? [
        {name: 'name', label: 'ชื่อเต็มผู้ลงนาม', placeholder: 'เช่น นายสมชาย ใจดี'},
        {name: 'position', label: 'ตำแหน่ง', kind: 'textarea'},
        {name: 'acting', label: 'ลงนามแทน', kind: 'select', options: org.state.acting.map((text) => [text, text === '' ? '— ไม่ได้ลงนามแทน —' : text])},
        {name: 'acting_for', label: 'ตำแหน่งที่ลงนามแทน', placeholder: 'เช่น ผู้อำนวยการสำนักงานทดสอบ'},
        {name: 'valid_from', label: 'มีอำนาจลงนามตั้งแต่', kind: 'date', hint: 'ว่างไว้ = ไม่จำกัด'},
        {name: 'valid_to', label: 'ถึงวันที่', kind: 'date', hint: 'เช่น วันสุดท้ายของคำสั่งให้รักษาราชการแทน ว่างไว้ = ไม่จำกัด'}
      ]
      : [
        {name: 'salutation', label: 'คำขึ้นต้น', list: 'saraban-org-salutations'},
        {name: 'name', label: 'ชื่อหรือตำแหน่งผู้รับ', placeholder: 'เช่น ผู้ว่าราชการจังหวัดเชียงใหม่'}
      ];
    const nodes = defs.map((def) => {
      const field = orgField(def, entry ? entry[def.name] : (def.name === 'salutation' ? 'เรียน' : ''));
      inputs[def.name] = field.input;
      return field.wrap;
    });
    if (kind === 'recipient') {
      const list = document.createElement('datalist');
      list.id = 'saraban-org-salutations';
      org.state.salutations.forEach((text) => {
        const option = document.createElement('option');
        option.value = text;
        list.appendChild(option);
      });
      nodes.push(list);
    }
    const actions = sarabanEl('div', 'saraban-actions');
    const save = sarabanEl('button', 'btn btn-primary icon-save', entry ? 'บันทึกการแก้ไข' : (kind === 'signer' ? 'เพิ่มผู้ลงนาม' : 'เพิ่มผู้รับ'));
    save.type = 'button';
    save.addEventListener('click', async () => {
      const body = {id: entry ? entry.id : 0, kind};
      Object.entries(inputs).forEach(([name, input]) => {
        body[name] = input.value;
      });
      const result = await sarabanPost('api/saraban/org/entry', body);
      if (showOrgError(error, result)) {
        renderOrg(result.data);
        NotificationManager.success('บันทึกแล้ว');
      }
    });
    actions.appendChild(save);
    if (entry) {
      const cancel = sarabanEl('button', 'btn', 'ยกเลิก');
      cancel.type = 'button';
      cancel.addEventListener('click', () => entryForm(kind, target, null));
      actions.appendChild(cancel);
    }
    target.replaceChildren(sarabanEl('h3', '', entry ? 'แก้ไข ' + entry.name : (kind === 'signer' ? 'เพิ่มผู้ลงนาม' : 'เพิ่มผู้รับ')), ...nodes, actions, error);
  };

  const renderList = (kind, list, items, form) => {
    if (!items.length) {
      list.replaceChildren(sarabanEl('li', 'saraban-empty', kind === 'signer' ? 'ยังไม่มีผู้ลงนาม' : 'ยังไม่มีผู้รับ'));
      return;
    }
    list.replaceChildren(...items.map((item) => {
      const li = sarabanEl('li');
      const text = sarabanEl('div', 'saraban-directory-text');
      if (kind === 'signer') {
        text.appendChild(sarabanEl('strong', '', '(' + item.name + ')'));
        item.lines.split('\n').forEach((line) => text.appendChild(sarabanEl('span', '', line)));
        if (item.period) {
          text.appendChild(sarabanEl('span', 'saraban-period' + (item.active ? '' : ' saraban-period-off'),
            'มีอำนาจลงนาม ' + item.period + (item.active ? '' : ' (วันนี้อยู่นอกช่วง)')));
        }
      } else {
        text.appendChild(sarabanEl('strong', '', item.salutation + ' ' + item.name));
      }
      const edit = sarabanEl('button', 'btn icon-edit', 'แก้ไข');
      edit.type = 'button';
      edit.addEventListener('click', () => {
        entryForm(kind, form, item);
        form.scrollIntoView({block: 'nearest', behavior: 'smooth'});
      });
      const remove = sarabanEl('button', 'btn btn-danger icon-delete', 'ลบ');
      remove.type = 'button';
      remove.addEventListener('click', async () => {
        if (!window.confirm('ลบ ' + item.name + '? หนังสือที่เคยใช้ชื่อนี้ไม่เปลี่ยน')) return;
        const result = await sarabanPost('api/saraban/org/remove', {id: item.id});
        if (result.ok && result.data) {
          renderOrg(result.data);
        } else {
          NotificationManager.error(result.message || 'ลบไม่สำเร็จ');
        }
      });
      li.append(text, edit, remove);
      return li;
    }));
  };

  const renderOrg = (data) => {
    org.state = data;
    renderProfile(data);
    renderList('signer', refs.signers, data.signers, refs.signerForm);
    renderList('recipient', refs.recipients, data.recipients, refs.recipientForm);
    entryForm('signer', refs.signerForm, null);
    entryForm('recipient', refs.recipientForm, null);
  };

  sarabanGet('api/saraban/org').then((result) => {
    if (showOrgError(refs.orgError, result)) renderOrg(result.data);
  });

  refs.saveOrg.addEventListener('click', async () => {
    const profile = {};
    Object.entries(org.inputs).forEach(([name, input]) => {
      profile[name] = input.value;
    });
    const result = await sarabanPost('api/saraban/org/profile', {profile});
    if (showOrgError(refs.orgError, result)) {
      renderOrg(result.data);
      NotificationManager.success('บันทึกข้อมูลหน่วยงานแล้ว');
    }
  });
};
