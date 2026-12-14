/**
 * modules/saraban/admin.js
 *
 * ระบบสารบรรณ (เฟส 1–4: เอกสารส่วนตัว ทะเบียนเลข สารบรรณองค์กร และผู้ช่วยงานเขียน)
 *
 * - route ของโมดูล
 * - sarabanOverview / sarabanChooser : หน้าเอกสารของฉัน และหน้าเลือกแบบ
 * - sarabanEditor   : หน้าร่างหนังสือ — สร้างช่องกรอกจากนิยามแบบที่ API ส่งมา
 *                     แล้ววาดตัวอย่าง A4 จาก "บล็อก" ชุดเดียวกับที่ใช้สร้าง Word/PDF
 * - sarabanTemplates: คลังต้นแบบข้อความ (ใช้ ปักหมุด คัดลอก แชร์ ลบ)
 * - sarabanNumbers  : ทะเบียนเลข (ดู กรองตามทะเบียนและปี ยกเลิกเลขพร้อมเหตุผล)
 * - sarabanSettings : ข้อมูลหน่วยงาน ผู้ลงนาม สมุดผู้รับ ตราครุฑ และความพร้อมของตัวแปลง PDF
 * - sarabanQueue    : งานรอฉันตามบทบาท (ผู้ตรวจ ผู้ลงนาม งานสารบรรณ) และหนังสือรับที่มอบหมาย
 * - sarabanCase     : แฟ้มหนังสือ — ขั้นตอน ปุ่มคำสั่งที่เซิร์ฟเวอร์อนุญาต ไฟล์ การส่ง ประวัติ
 * - sarabanIncoming : ทะเบียนรับ — ลงรับ เตือนรับซ้ำ มอบหมาย ปิดงาน ยกเลิกเลขรับ
 * - sarabanArchive  : ทะเบียนส่งและคลัง
 * - ผู้ช่วยงานเขียน: แผงในหน้าร่าง (ร่าง ปรับภาษา ตรวจคำ ร่างตอบ) และในหนังสือรับ (สรุป)
 *                     ดูข้อมูลที่จะส่งและยืนยันก่อนทุกครั้ง รับข้อเสนอทีละช่องและย้อนกลับได้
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
  RouterManager.register('/saraban-queue', {
    template: 'saraban/queue.html',
    title: 'งานรอฉัน',
    requireAuth: true
  });
  RouterManager.register('/saraban-case', {
    template: 'saraban/case.html',
    title: 'แฟ้มหนังสือ',
    requireAuth: true,
    menuPath: '/saraban-queue'
  });
  RouterManager.register('/saraban-incoming', {
    template: 'saraban/incoming.html',
    title: 'ทะเบียนรับ',
    requireAuth: true
  });
  RouterManager.register('/saraban-archive', {
    template: 'saraban/archive.html',
    title: 'ทะเบียนส่งและคลัง',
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
 * ขนาดไฟล์อ่านง่าย
 *
 * @param {number} bytes
 * @returns {string}
 */
function sarabanSize(bytes) {
  if (bytes >= 1048576) return (bytes / 1048576).toFixed(1) + ' MB';
  if (bytes >= 1024) return Math.round(bytes / 1024) + ' KB';
  return bytes + ' B';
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
    refs.submit.disabled = busy;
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
    refs.enclosures.hidden = false;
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


  /* ----- ส่งตรวจ ไฟล์แนบ ชั้นการเข้าถึง (เฟส 3) ----- */

  const renderFiles = (files) => {
    refs.enclosureCount.textContent = files.length ? '(' + files.length + ')' : '';
    if (!files.length) {
      refs.files.replaceChildren(sarabanEl('li', 'saraban-empty', 'ยังไม่มีไฟล์แนบ'));
      return;
    }
    refs.files.replaceChildren(...files.map((file) => {
      const li = sarabanEl('li');
      const link = sarabanEl('a', '', file.name);
      link.href = new URL('api/saraban/files/download?id=' + file.id, document.baseURI).toString();
      link.target = '_blank';
      link.rel = 'noopener';
      li.appendChild(link);
      li.appendChild(sarabanEl('span', 'saraban-hint', ' ' + sarabanSize(file.size)));
      const remove = sarabanEl('button', 'btn btn-danger icon-delete', 'ลบ');
      remove.type = 'button';
      remove.addEventListener('click', async () => {
        if (!window.confirm('ลบไฟล์ ' + file.name + '?')) return;
        const result = await sarabanPost('api/saraban/files/remove', {id: file.id});
        if (!result.ok || !result.data) {
          NotificationManager.error(result.message || 'ลบไฟล์ไม่สำเร็จ');
          return;
        }
        renderFiles(result.data.files);
      });
      li.appendChild(remove);
      return li;
    }));
  };

  refs.upload.addEventListener('click', async () => {
    const file = refs.file.files[0];
    if (!file) {
      NotificationManager.error('กรุณาเลือกไฟล์');
      return;
    }
    if (state.dirty || state.id === 0) {
      if (!(await save())) return;
    }
    const body = new FormData();
    body.append('document_id', String(state.id));
    body.append('file', file);
    refs.upload.disabled = true;
    const result = await sarabanPost('api/saraban/files/upload', body);
    refs.upload.disabled = false;
    if (!result.ok || !result.data) {
      NotificationManager.error(result.message || 'แนบไฟล์ไม่สำเร็จ');
      return;
    }
    refs.file.value = '';
    renderFiles(result.data.files);
    NotificationManager.success(result.message || 'แนบไฟล์แล้ว');
  });

  refs.restricted.addEventListener('change', async () => {
    if (state.id === 0 && !(await save())) {
      refs.restricted.checked = !refs.restricted.checked;
      return;
    }
    const result = await sarabanPost('api/saraban/workflow/access', {id: state.id, access: refs.restricted.checked ? 'restricted' : 'normal'});
    if (!result.ok) {
      refs.restricted.checked = !refs.restricted.checked;
      NotificationManager.error(result.message || 'เปลี่ยนชั้นการเข้าถึงไม่สำเร็จ');
      return;
    }
    NotificationManager.success(result.message);
  });

  refs.submit.addEventListener('click', async () => {
    if (!(await ensureExportable())) return;
    if (!window.confirm('ส่งหนังสือนี้ให้ผู้ตรวจ? หลังส่งแล้วแก้ไม่ได้จนกว่าจะดึงกลับหรือถูกตีกลับ')) return;
    setBusy(true);
    const result = await sarabanPost('api/saraban/workflow/act', {id: state.id, action: 'submit', expected_status: state.status});
    setBusy(false);
    if (!result.ok) {
      NotificationManager.error(result.message || 'ส่งตรวจไม่สำเร็จ');
      return;
    }
    NotificationManager.success(result.message || 'ส่งตรวจแล้ว');
    state.dirty = false;
    RouterManager.navigate('/saraban-case?id=' + state.id);
  });

  /* ----- ผู้ช่วยงานเขียน (เฟส 4) ----- */

  // ทุกครั้งต้องดูข้อความที่จะส่งและกดยืนยันก่อน คำตอบเป็นข้อเสนอรายช่องที่ผู้ใช้เลือกรับเองและย้อนกลับได้
  const ai = {status: null, request: null, prepared: null, incomingId: Number(query.get('incoming') || 0), applied: {}};

  const aiTasks = () => {
    const tasks = (ai.status.tasks || []).filter((task) => task.value !== 'summarize' && (task.value !== 'reply' || ai.incomingId > 0));
    return tasks;
  };

  const aiWritableFields = () => {
    const writable = ai.status.writable || [];
    const result = [];
    (state.form.fields || []).forEach((group) => (group.fields || []).forEach((def) => {
      if (writable.includes(def.name) && (def.kind === 'text' || def.kind === 'textarea')) result.push(def);
    }));
    return result;
  };

  const aiReset = () => {
    ai.prepared = null;
    ai.request = null;
    refs.aiConfirm.hidden = true;
  };

  const aiSyncForm = () => {
    const task = refs.aiTask.value;
    refs.aiFieldWrap.hidden = !(task === 'polish' || task === 'spell');
    refs.aiPurposeWrap.hidden = task !== 'draft';
    aiReset();
  };

  const aiList = (host, items, className) => {
    host.replaceChildren(...items.map((text) => sarabanEl('li', className || '', text)));
    host.hidden = items.length === 0;
  };

  const setupAi = (status) => {
    ai.status = status || {available: false};
    refs.aiPanel.hidden = !ai.status.available;
    if (!ai.status.available) return;
    refs.aiProvider.textContent = '(' + ai.status.provider_label + (ai.status.local ? ', ประมวลผลในหน่วยงาน' : ', บริการภายนอก') + ')';
    refs.aiTask.replaceChildren(...aiTasks().map((task) => {
      const option = sarabanEl('option', '', task.text);
      option.value = task.value;
      return option;
    }));
    refs.aiField.replaceChildren(...aiWritableFields().map((def) => {
      const option = sarabanEl('option', '', def.label);
      option.value = def.name;
      return option;
    }));
    if (ai.incomingId > 0) {
      refs.aiTask.value = 'reply';
      refs.aiPanel.open = true;
    }
    aiSyncForm();
  };

  refs.aiTask.addEventListener('change', aiSyncForm);
  refs.aiField.addEventListener('change', aiReset);
  refs.aiPurpose.addEventListener('input', aiReset);

  refs.aiPrepare.addEventListener('click', async () => {
    const task = refs.aiTask.value;
    // เก็บสิ่งที่ส่งไว้ทั้งชุด ตอนยืนยันส่งชุดเดิมทุกตัวอักษร ระบบจึงตรวจได้ว่าตรงกับที่ผู้ใช้เห็น
    const request = {task, type: state.type, document_id: state.id || 0, data: JSON.parse(JSON.stringify(state.data))};
    if (task === 'draft') request.purpose = refs.aiPurpose.value;
    if (task === 'polish' || task === 'spell') request.field = refs.aiField.value;
    if (task === 'reply') request.incoming_id = ai.incomingId;
    refs.aiPrepare.disabled = true;
    const result = await sarabanPost('api/saraban/ai/prepare', request);
    refs.aiPrepare.disabled = false;
    if (!result.ok || !result.data) {
      NotificationManager.error(result.message || 'เตรียมข้อมูลไม่สำเร็จ');
      return;
    }
    const data = result.data;
    ai.request = request;
    ai.prepared = data;
    const facts = [
      'ส่งให้: ' + data.provider_label + (data.local ? ' (ประมวลผลในหน่วยงาน)' : ' (บริการภายนอก ข้อมูลออกนอกหน่วยงาน)'),
      'ความยาว ' + data.chars.toLocaleString('th-TH') + ' ตัวอักษร ยืนยันได้ภายใน ' + Math.round(data.expires_in / 60) + ' นาที'
    ];
    if (data.redactions.length) {
      facts.push('ปกปิดก่อนส่ง: ' + data.redactions.map((item) => item.kind + ' ' + item.count + ' รายการ').join(', ') + ' ระบบใส่ค่าเดิมคืนในคำตอบให้');
    }
    if (data.fields.length) facts.push('ผู้ช่วยเสนอได้เฉพาะช่อง: ' + data.fields.map((item) => item.label).join(', '));
    aiList(refs.aiFacts, facts);
    aiList(refs.aiPrepWarnings, [...data.warnings, ...data.notes]);
    refs.aiPreview.textContent = data.preview;
    refs.aiConfirm.hidden = false;
    refs.aiRun.disabled = false;
    refs.aiConfirm.scrollIntoView({block: 'nearest', behavior: 'smooth'});
  });

  refs.aiCancel.addEventListener('click', aiReset);

  refs.aiRun.addEventListener('click', async () => {
    if (!ai.prepared || !ai.request) return;
    refs.aiRun.disabled = true;
    refs.aiRun.textContent = 'กำลังรอผู้ช่วย…';
    const result = await sarabanPost('api/saraban/ai/run', Object.assign({token: ai.prepared.token}, ai.request));
    refs.aiRun.textContent = 'ยืนยันส่ง';
    refs.aiRun.disabled = false;
    if (!result.ok || !result.data) {
      NotificationManager.error(result.message || 'ผู้ช่วยทำงานไม่สำเร็จ');
      return;
    }
    refs.aiConfirm.hidden = true;
    ai.prepared = null;
    renderAiResult(result.data);
  });

  const renderAiResult = (data) => {
    refs.aiResult.hidden = false;
    aiList(refs.aiWarnings, data.warnings || [], 'saraban-ai-warning');
    const asks = [...(data.questions || []), ...(data.changes || []).map((text) => 'แก้คำ: ' + text)];
    if (asks.length) {
      const list = sarabanEl('ul');
      asks.forEach((text) => list.appendChild(sarabanEl('li', '', text)));
      refs.aiQuestions.replaceChildren(sarabanEl('strong', '', 'ตรวจหรือเติมเอง'), list);
    }
    refs.aiQuestions.hidden = asks.length === 0;
    if (!data.suggestions.length) {
      refs.aiSuggestions.replaceChildren(sarabanEl('p', 'saraban-empty', 'ไม่มีข้อความที่เสนอให้เปลี่ยน'));
      return;
    }
    refs.aiSuggestions.replaceChildren(...data.suggestions.map((item) => {
      const box = sarabanEl('section', 'saraban-ai-suggestion');
      box.appendChild(sarabanEl('h4', '', item.label));
      const compare = sarabanEl('div', 'saraban-ai-compare');
      const before = sarabanEl('div', 'saraban-ai-before');
      before.appendChild(sarabanEl('small', '', 'ข้อความเดิม'));
      before.appendChild(sarabanEl('pre', '', item.before || '(ว่าง)'));
      const after = sarabanEl('div', 'saraban-ai-after');
      after.appendChild(sarabanEl('small', '', 'ข้อความที่เสนอ'));
      after.appendChild(sarabanEl('pre', '', item.after));
      compare.append(before, after);
      box.appendChild(compare);
      const apply = sarabanEl('button', 'btn btn-primary icon-valid', 'ใช้ข้อความนี้');
      apply.type = 'button';
      const undo = sarabanEl('button', 'btn icon-undo', 'ย้อนกลับ');
      undo.type = 'button';
      undo.hidden = true;
      apply.addEventListener('click', () => {
        // เก็บค่าก่อนรับ เพื่อย้อนกลับเป็นค่าที่อยู่ในช่องจริง ณ ตอนกด (อาจแก้ไปหลังส่งให้ผู้ช่วยแล้ว)
        ai.applied[item.field] = state.data[item.field];
        state.data[item.field] = item.after;
        buildForm();
        attachDirectory();
        changed();
        apply.hidden = true;
        undo.hidden = false;
        box.classList.add('applied');
      });
      undo.addEventListener('click', () => {
        if (Object.prototype.hasOwnProperty.call(ai.applied, item.field)) {
          state.data[item.field] = ai.applied[item.field];
          delete ai.applied[item.field];
          buildForm();
          attachDirectory();
          changed();
        }
        apply.hidden = false;
        undo.hidden = true;
        box.classList.remove('applied');
      });
      const actions = sarabanEl('div', 'saraban-actions');
      actions.append(apply, undo);
      box.appendChild(actions);
      return box;
    }));
  };

  /* ----- โหลด ----- */

  const params = query.get('id') ? {id: query.get('id')} : {type: query.get('type') || '', template: query.get('template') || ''};
  sarabanGet('api/saraban/document', params).then((result) => {
    if (!result.ok || !result.data) {
      refs.subtitle.textContent = result.message || 'เปิดเอกสารไม่สำเร็จ';
      sarabanNotices(refs.notices, [result.message || 'เปิดเอกสารไม่สำเร็จ']);
      return;
    }
    const doc = result.data.document;
    // ฉบับที่ส่งเข้าขั้นตอนแล้วแก้ไม่ได้ เปิดเป็นแฟ้มหนังสือแทน
    if (doc.id && doc.editable === false) {
      RouterManager.navigate('/saraban-case?id=' + doc.id);
      return;
    }
    state.id = doc.id;
    state.status = doc.status || 'draft';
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
    if (doc.last_return) {
      refs.returned.replaceChildren(
        sarabanEl('strong', '', 'ถูกตีกลับให้แก้'),
        sarabanEl('p', '', doc.last_return.reason),
        sarabanEl('small', '', (doc.last_return.actor || '') + ' ' + doc.last_return.at)
      );
      refs.returned.hidden = false;
    }
    refs.enclosures.hidden = !doc.id;
    refs.restricted.checked = doc.access === 'restricted';
    renderFiles(doc.files || []);
    if (doc.version_no > 1) refs.title.textContent += ' (รุ่น ' + doc.version_no + ')';
    buildForm();
    attachDirectory();
    loadTemplates();
    setupAi(result.data.ai);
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
      refs.garuda.replaceChildren(img, sarabanEl('small', 'saraban-hint', data.garuda.uploaded
        ? 'ภาพที่อัปโหลดไว้ ลบแล้วระบบจะกลับไปใช้ภาพที่มากับระบบ'
        : 'ภาพที่มากับระบบ อัปโหลดภาพของหน่วยงานเพื่อใช้แทนได้'));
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

  // ผู้ช่วยงานเขียน (เฟส 4)
  const renderAi = (data) => {
    const settings = data.settings;
    refs.aiConnector.textContent = data.connector.enabled
      ? data.connector.label + (data.connector.local ? ' (ประมวลผลในหน่วยงาน)' : ' (บริการภายนอก)')
      : 'ยังไม่ได้เปิดตัวเชื่อม AI ของระบบ';
    refs.aiEnabled.checked = settings.enabled;
    refs.aiAll.checked = settings.all_departments;
    refs.aiExternal.checked = settings.allow_external;
    const legend = refs.aiDepartments.querySelector('legend');
    const boxes = data.departments.map((dept) => {
      const label = sarabanEl('label', 'saraban-check');
      const input = document.createElement('input');
      input.type = 'checkbox';
      input.value = String(dept.value);
      input.checked = settings.departments.includes(String(dept.value));
      label.append(input, sarabanEl('span', '', ' ' + dept.text));
      return label;
    });
    refs.aiDepartments.replaceChildren(legend, ...(boxes.length ? boxes : [sarabanEl('p', 'saraban-hint', 'ยังไม่มีแผนกในระบบ')]));
    refs.aiDepartments.disabled = settings.all_departments;
  };
  refs.aiAll.addEventListener('change', () => {
    refs.aiDepartments.disabled = refs.aiAll.checked;
  });
  sarabanGet('api/saraban/ai/settings').then((result) => {
    if (result.ok && result.data) renderAi(result.data);
  });
  refs.aiSave.addEventListener('click', async () => {
    if (refs.aiExternal.checked && !window.confirm('อนุญาตให้ส่งข้อความของหนังสือไปยังบริการ AI ภายนอกหน่วยงาน? ระบบปกปิดข้อมูลส่วนบุคคลและไม่ส่งหนังสือชั้นจำกัด แต่เนื้อหาอื่นจะออกนอกหน่วยงาน')) return;
    const departments = Array.from(refs.aiDepartments.querySelectorAll('input:checked')).map((input) => input.value);
    refs.aiSave.disabled = true;
    const result = await sarabanPost('api/saraban/ai/settings', {
      enabled: refs.aiEnabled.checked ? 1 : 0,
      all_departments: refs.aiAll.checked ? 1 : 0,
      allow_external: refs.aiExternal.checked ? 1 : 0,
      departments
    });
    refs.aiSave.disabled = false;
    if (!result.ok || !result.data) {
      NotificationManager.error(result.message || 'บันทึกไม่สำเร็จ');
      return;
    }
    renderAi(result.data);
    NotificationManager.success(result.data.status.available || !refs.aiEnabled.checked ? 'บันทึกแล้ว' : 'บันทึกแล้ว แต่ผู้ช่วยยังใช้ไม่ได้: ' + result.data.status.reason);
  });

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
    {name: 'signer_id', label: 'ผู้ลงนามประจำ', kind: 'select', hint: 'เติมให้ในฉบับใหม่ เปลี่ยนในแต่ละฉบับได้'},
    {name: 'number_first', label: 'ลำดับออกเลข', kind: 'select', options: [['0', 'ผู้มีอำนาจอนุมัติแล้ว งานสารบรรณจึงออกเลข'], ['1', 'ออกเลขก่อน แล้วผู้มีอำนาจอนุมัติ (ผู้อนุมัติเห็นเลขจริง)']]}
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

/* ------------------------------------------------------------------ */
/* เฟส 3: สารบรรณองค์กร (งานรอฉัน แฟ้มหนังสือ ทะเบียนรับ คลัง)          */
/* ------------------------------------------------------------------ */

/**
 * รหัสกันส่งซ้ำ (กดซ้ำหรือเครือข่ายส่งซ้ำได้ผลครั้งเดียว)
 *
 * @returns {string}
 */
function sarabanRequestKey() {
  if (window.crypto && typeof window.crypto.randomUUID === 'function') return window.crypto.randomUUID();
  return Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
}

/**
 * select จากรายการ {value, text}
 *
 * @param {Array<{value: string, text: string}>} options
 * @param {string} [selected]
 * @returns {HTMLSelectElement}
 */
function sarabanSelect(options, selected) {
  const select = document.createElement('select');
  options.forEach((option) => {
    const el = sarabanEl('option', '', option.text);
    el.value = String(option.value);
    if (String(option.value) === String(selected || '')) el.selected = true;
    select.appendChild(el);
  });
  return select;
}

/**
 * ช่องกรอกพร้อมป้าย
 *
 * @param {string} label
 * @param {HTMLElement} control
 * @param {string} [hint]
 * @returns {HTMLLabelElement}
 */
function sarabanField(label, control, hint) {
  const wrap = sarabanEl('label', 'saraban-field');
  wrap.appendChild(sarabanEl('span', 'saraban-label', label));
  wrap.appendChild(control);
  if (hint) wrap.appendChild(sarabanEl('small', 'saraban-hint', hint));
  return wrap;
}

/**
 * วันเวลาแบบอ่านง่าย (ปี พ.ศ.)
 *
 * @param {?string} value YYYY-MM-DD[ HH:MM:SS]
 * @returns {string}
 */
function sarabanWhen(value) {
  if (!value) return '';
  const match = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(value);
  if (!match) return value;
  const date = Number(match[3]) + '/' + Number(match[2]) + '/' + (Number(match[1]) + 543);
  return match[4] ? date + ' ' + match[4] + ':' + match[5] + ' น.' : date;
}

/**
 * ลิงก์เปิดไฟล์ (แท็บใหม่ ตรวจลายนิ้วมือที่เซิร์ฟเวอร์ทุกครั้ง)
 *
 * @param {{id: number, name: string}} file
 * @returns {HTMLAnchorElement}
 */
function sarabanFileLink(file) {
  const link = sarabanEl('a', '', file.name);
  link.href = new URL('api/saraban/files/download?id=' + file.id, document.baseURI).toString();
  link.target = '_blank';
  link.rel = 'noopener';
  return link;
}

/**
 * ตารางเล็กสำหรับรายการ
 *
 * @param {string[]} headers
 * @param {Array<Array<string|HTMLElement>>} rows
 * @param {Array<string>} [rowClasses]
 * @returns {HTMLElement}
 */
function sarabanTable(headers, rows, rowClasses) {
  const wrap = sarabanEl('div', 'table-responsive');
  const table = sarabanEl('table', 'saraban-number-table saraban-list-table');
  const thead = sarabanEl('thead');
  const head = sarabanEl('tr');
  headers.forEach((text) => head.appendChild(sarabanEl('th', '', text)));
  thead.appendChild(head);
  table.appendChild(thead);
  const tbody = sarabanEl('tbody');
  rows.forEach((cells, index) => {
    const tr = sarabanEl('tr', rowClasses && rowClasses[index] ? rowClasses[index] : '');
    cells.forEach((cell, col) => {
      const td = sarabanEl('td');
      td.dataset.label = headers[col] || '';
      if (cell instanceof Node) td.appendChild(cell);
      else td.textContent = cell === null || cell === undefined ? '' : String(cell);
      tr.appendChild(td);
    });
    tbody.appendChild(tr);
  });
  table.appendChild(tbody);
  wrap.appendChild(table);
  return wrap;
}

/**
 * ลิงก์ภายในแอป (ใช้ RouterManager)
 *
 * @param {string} text
 * @param {string} path
 * @returns {HTMLAnchorElement}
 */
function sarabanLink(text, path) {
  const link = sarabanEl('a', '', text);
  link.href = path;
  link.addEventListener('click', (event) => {
    event.preventDefault();
    RouterManager.navigate(path);
  });
  return link;
}

/* ----- งานรอฉัน ----- */

window.sarabanQueue = function (element) {
  const refs = sarabanRefs(element);

  const docRow = (item) => [
    sarabanLink(item.title || '(ไม่มีชื่อเรื่อง)', '/saraban-case?id=' + item.id),
    item.type_label,
    item.doc_no || '',
    item.owner,
    item.status_label,
    sarabanWhen(item.status_at)
  ];

  const incomingRow = (item) => [
    sarabanLink(item.subject, '/saraban-incoming?id=' + item.id),
    item.receive_no,
    item.sender,
    item.urgency_label,
    item.due_date ? sarabanWhen(item.due_date) + (item.overdue ? ' (เลยกำหนด)' : '') : ''
  ];

  const load = async () => {
    refs.reload.disabled = true;
    const result = await sarabanGet('api/saraban/workflow/queue');
    refs.reload.disabled = false;
    if (!result.ok || !result.data) {
      sarabanNotices(refs.notices, [result.message || 'โหลดงานไม่สำเร็จ']);
      return;
    }
    sarabanNotices(refs.notices, []);
    const data = result.data;
    refs.roles.textContent = data.role_labels.length
      ? 'บทบาทของคุณ: ' + data.role_labels.join(' ') + (data.total ? ' งานค้าง ' + data.total + ' รายการ' : ' ไม่มีงานค้าง')
      : (data.total ? 'งานค้าง ' + data.total + ' รายการ' : 'ไม่มีงานค้าง');
    const sections = data.groups.filter((group) => group.items.length || group.key === 'mine').map((group) => {
      const section = sarabanEl('section', 'saraban-queue-group');
      section.appendChild(sarabanEl('h2', '', group.label + ' (' + group.items.length + ')'));
      if (!group.items.length) {
        section.appendChild(sarabanEl('p', 'saraban-empty', 'ไม่มีรายการ'));
      } else if (group.key === 'incoming') {
        section.appendChild(sarabanTable(['เรื่อง', 'เลขรับ', 'จาก', 'ความเร่งด่วน', 'กำหนดตอบ'],
          group.items.map(incomingRow), group.items.map((item) => (item.overdue ? 'is-overdue' : ''))));
      } else {
        section.appendChild(sarabanTable(['เรื่อง', 'ชนิด', 'เลขที่', 'เจ้าของเรื่อง', 'ขั้นตอน', 'เมื่อ'], group.items.map(docRow)));
      }
      return section;
    });
    refs.groups.replaceChildren(...sections);
  };

  refs.reload.addEventListener('click', load);
  load();
};

/* ----- แฟ้มหนังสือ ----- */

window.sarabanCase = function (element) {
  const refs = sarabanRefs(element);
  const id = Number(new URLSearchParams(window.location.search).get('id')) || 0;
  let current = null;
  let busy = false;

  const closeForm = () => {
    refs.form.hidden = true;
    refs.form.replaceChildren();
  };

  const run = async (action, extra = {}) => {
    if (busy) return false;
    busy = true;
    element.querySelectorAll('[data-ref="actions"] button, [data-ref="form"] button').forEach((button) => {
      button.disabled = true;
    });
    const result = await sarabanPost('api/saraban/workflow/act', {
      id: current.document.id,
      action,
      expected_status: current.document.status,
      ...extra
    });
    busy = false;
    if (!result.ok) {
      NotificationManager.error(result.message || 'ทำรายการไม่สำเร็จ');
      render(current);
      return false;
    }
    NotificationManager.success(result.message || 'บันทึกแล้ว');
    closeForm();
    if (!result.data || !result.data.case) {
      RouterManager.navigate('/saraban-queue');
      return true;
    }
    render(result.data.case);
    return true;
  };

  const reasonForm = (entry) => {
    const text = document.createElement('textarea');
    text.rows = 3;
    text.maxLength = 1000;
    text.required = true;
    const ok = sarabanEl('button', 'btn btn-primary', entry.label);
    ok.type = 'button';
    const cancel = sarabanEl('button', 'btn', 'ยกเลิก');
    cancel.type = 'button';
    cancel.addEventListener('click', closeForm);
    ok.addEventListener('click', () => {
      if (text.value.trim().length < 3) {
        NotificationManager.error('กรุณาระบุเหตุผลอย่างน้อย 3 ตัวอักษร');
        text.focus();
        return;
      }
      run(entry.action, {reason: text.value.trim()});
    });
    const actions = sarabanEl('div', 'saraban-actions');
    actions.append(ok, cancel);
    refs.form.replaceChildren(
      sarabanEl('h2', '', entry.label),
      sarabanField(entry.action === 'return' ? 'เหตุผลที่ตีกลับ (เจ้าของเรื่องเห็นข้อความนี้)' : 'เหตุผลที่ต้องแก้หลังลงนาม', text),
      actions
    );
    refs.form.hidden = false;
    text.focus();
  };

  const sendForm = (entry) => {
    const channel = sarabanSelect([{value: '', text: 'เลือกช่องทาง'}].concat(current.channels));
    const recipient = document.createElement('input');
    recipient.maxLength = 255;
    const reference = document.createElement('input');
    reference.maxLength = 255;
    const sentAt = document.createElement('input');
    sentAt.type = 'datetime-local';
    const ok = sarabanEl('button', 'btn btn-primary', entry.label);
    ok.type = 'button';
    const cancel = sarabanEl('button', 'btn', 'ยกเลิก');
    cancel.type = 'button';
    cancel.addEventListener('click', closeForm);
    const key = sarabanRequestKey();
    ok.addEventListener('click', () => {
      if (!channel.value || !recipient.value.trim()) {
        NotificationManager.error('กรุณาเลือกช่องทางและระบุผู้รับ');
        return;
      }
      run('send', {
        request_key: key,
        dispatch: {channel: channel.value, recipient: recipient.value.trim(), reference: reference.value.trim(), sent_at: sentAt.value}
      });
    });
    const grid = sarabanEl('div', 'saraban-org');
    grid.append(
      sarabanField('ช่องทาง', channel),
      sarabanField('ผู้รับ', recipient, 'ส่วนราชการหรือบุคคลที่ส่งถึง'),
      sarabanField('หลักฐานการส่ง', reference, 'เช่น เลขพัสดุ เลขที่ในระบบปลายทาง'),
      sarabanField('วันเวลาที่ส่ง', sentAt, 'เว้นว่าง = ตอนนี้')
    );
    const actions = sarabanEl('div', 'saraban-actions');
    actions.append(ok, cancel);
    refs.form.replaceChildren(sarabanEl('h2', '', entry.label), grid, actions);
    refs.form.hidden = false;
    channel.focus();
  };

  const onAction = (entry) => {
    const doc = current.document;
    if (entry.needs_reason) {
      reasonForm(entry);
      return;
    }
    if (entry.action === 'send') {
      sendForm(entry);
      return;
    }
    if (entry.action === 'sign') {
      if (current.errors.length) {
        NotificationManager.error('หนังสือยังไม่ครบ ลงนามไม่ได้');
        return;
      }
      if (!window.confirm('ลงนามหนังสือ "' + doc.title + '" ' + (doc.doc_no ? 'ที่ ' + doc.doc_no : '') + '?\nระบบจะเก็บไฟล์ PDF ฉบับลงนามพร้อมลายนิ้วมือ แก้ไขภายหลังต้องเปิดรุ่นใหม่')) return;
      run('sign', {content_hash: doc.content_hash});
      return;
    }
    if (entry.action === 'number') {
      if (!window.confirm('ออกเลขหนังสือให้ "' + doc.title + '"? เลขที่ออกแล้วไม่นำกลับมาใช้ซ้ำ')) return;
      run('number', {request_key: sarabanRequestKey()});
      return;
    }
    if (!window.confirm(entry.label + ' "' + doc.title + '"?')) return;
    run(entry.action);
  };

  const renderSteps = () => {
    const doc = current.document;
    const order = current.order.map((step) => step.status);
    const at = order.indexOf(doc.status === 'returned' ? 'draft' : doc.status);
    refs.steps.replaceChildren(...current.order.map((step, index) => {
      const li = sarabanEl('li', index < at ? 'is-done' : (index === at ? 'is-current' : ''), step.label);
      if (index === at) li.setAttribute('aria-current', 'step');
      return li;
    }));
  };

  const renderFacts = () => {
    const doc = current.document;
    const facts = [
      ['ชนิด', doc.type_label],
      ['ขั้นตอน', doc.status_label + (doc.status_at ? ' เมื่อ ' + sarabanWhen(doc.status_at) : '')],
      ['ขั้นถัดไป', doc.next_label || 'จบขั้นตอน'],
      ['เลขที่', doc.doc_no || 'ยังไม่ออกเลข'],
      ['ลงวันที่', doc.doc_date ? sarabanWhen(doc.doc_date) : ''],
      ['เจ้าของเรื่อง', doc.owner],
      ['แผนก', doc.department || 'ไม่ระบุ'],
      ['ชั้นการเข้าถึง', doc.access === 'restricted' ? 'จำกัดเฉพาะผู้เกี่ยวข้อง' : 'ปกติ'],
      ['รุ่น', String(doc.version_no) + ' (ฉบับแก้ที่ ' + doc.revision + ')']
    ];
    refs.facts.replaceChildren(...facts.flatMap(([label, value]) => [sarabanEl('dt', '', label), sarabanEl('dd', '', value)]));
  };

  const renderFiles = () => {
    if (!current.files.length) {
      refs.files.replaceChildren(sarabanEl('li', 'saraban-empty', 'ยังไม่มีไฟล์'));
      return;
    }
    refs.files.replaceChildren(...current.files.map((file) => {
      const li = sarabanEl('li', file.kind === 'signed' ? 'is-signed' : '');
      li.appendChild(sarabanFileLink(file));
      li.appendChild(sarabanEl('span', 'saraban-hint',
        ' ' + (file.kind === 'signed' ? 'ฉบับลงนาม รุ่น ' + file.version_no : 'สิ่งที่ส่งมาด้วย') + ' ' + sarabanSize(file.size)));
      return li;
    }));
  };

  const renderDispatches = () => {
    if (!current.dispatches.length) {
      refs.dispatches.replaceChildren(sarabanEl('p', 'saraban-empty', 'ยังไม่มีการส่ง'));
      return;
    }
    refs.dispatches.replaceChildren(sarabanTable(['ส่งเมื่อ', 'ช่องทาง', 'ถึง', 'หลักฐาน', 'ตอบรับ'], current.dispatches.map((item) => {
      let ack = item.acknowledged_at ? sarabanWhen(item.acknowledged_at) + (item.ack_note ? ' ' + item.ack_note : '') : 'ยังไม่ตอบรับ';
      if (!item.acknowledged_at && current.can_acknowledge) {
        const button = sarabanEl('button', 'btn', 'บันทึกตอบรับ');
        button.type = 'button';
        button.addEventListener('click', async () => {
          const note = window.prompt('หมายเหตุการตอบรับ (ถ้ามี) เช่น เลขรับของปลายทาง', '');
          if (note === null) return;
          button.disabled = true;
          const result = await sarabanPost('api/saraban/workflow/acknowledge', {dispatch_id: item.id, note});
          if (!result.ok) {
            button.disabled = false;
            NotificationManager.error(result.message || 'บันทึกไม่สำเร็จ');
            return;
          }
          NotificationManager.success(result.message);
          load();
        });
        ack = button;
      }
      return [sarabanWhen(item.sent_at), item.channel_label, item.recipient, item.reference || '', ack];
    })));
  };

  const renderHistory = () => {
    refs.history.replaceChildren(...current.history.map((event) => {
      const li = sarabanEl('li');
      li.appendChild(sarabanEl('strong', '', event.label));
      li.appendChild(sarabanEl('span', '', ' ' + (event.actor || '') + ' ' + sarabanWhen(event.at)));
      if (event.reason) li.appendChild(sarabanEl('p', '', event.reason));
      return li;
    }));
  };

  const render = (data) => {
    current = data;
    const doc = data.document;
    refs.title.textContent = doc.title || '(ไม่มีชื่อเรื่อง)';
    refs.subtitle.textContent = doc.type_label + (doc.doc_no ? ' ที่ ' + doc.doc_no : '') + ' · ' + doc.status_label;
    const notices = [];
    if (data.last_return && doc.status === 'returned') {
      notices.push('ตีกลับโดย ' + (data.last_return.actor || '') + ': ' + data.last_return.reason);
    }
    if (data.errors.length && !['signed', 'sent', 'archived'].includes(doc.status)) {
      notices.push('หนังสือยังไม่ครบ ' + data.errors.length + ' รายการ เจ้าของเรื่องต้องแก้ก่อนลงนาม');
    }
    sarabanNotices(refs.notices, notices);
    const buttons = data.actions.map((entry) => {
      const danger = entry.action === 'return' || entry.action === 'withdraw';
      const button = sarabanEl('button', 'btn ' + (danger ? '' : 'btn-primary'), entry.label);
      button.type = 'button';
      button.addEventListener('click', () => onAction(entry));
      return button;
    });
    if (doc.editable && doc.is_owner) {
      buttons.unshift(sarabanLink('แก้ไขร่าง', '/saraban-edit?id=' + doc.id));
      buttons[0].className = 'btn icon-edit';
    }
    refs.actions.replaceChildren(...buttons);
    renderSteps();
    renderFacts();
    renderFiles();
    renderDispatches();
    renderHistory();
    if (data.layout) sarabanRenderPreview(refs.preview, data.layout, data.garuda);
    refs.verifyResult.hidden = true;
  };

  const load = async () => {
    if (!id) {
      sarabanNotices(refs.notices, ['ไม่ได้ระบุหนังสือ']);
      return;
    }
    const result = await sarabanGet('api/saraban/workflow/view', {id});
    if (!result.ok || !result.data) {
      refs.subtitle.textContent = '';
      sarabanNotices(refs.notices, [result.message || 'เปิดแฟ้มหนังสือไม่ได้']);
      return;
    }
    closeForm();
    render(result.data);
  };

  refs.verify.addEventListener('click', async () => {
    refs.verify.disabled = true;
    const result = await sarabanGet('api/saraban/workflow/verify', {id});
    refs.verify.disabled = false;
    if (!result.data) {
      NotificationManager.error(result.message || 'ตรวจไม่สำเร็จ');
      return;
    }
    const lines = result.data.ok
      ? [result.message]
      : result.data.problems;
    refs.verifyResult.replaceChildren(...lines.map((text) => sarabanEl('li', result.data.ok ? 'icon-valid' : 'icon-warning', text)));
    refs.verifyResult.hidden = false;
  });

  load();
};

/* ----- ทะเบียนรับ ----- */

/**
 * แผงผู้ช่วยในหนังสือรับ: ดูข้อมูลที่จะส่ง → ยืนยัน → สรุป / ไปร่างหนังสือตอบ
 *
 * @param {Object} item หนังสือรับ
 * @param {Object} status สถานะผู้ช่วยจาก API
 * @returns {HTMLElement}
 */
function sarabanAiIncoming(item, status) {
  const box = sarabanEl('div', 'saraban-ai');
  box.appendChild(sarabanEl('p', 'saraban-hint', 'ผู้ช่วยอ่านรายละเอียดและไฟล์ PDF ที่มีข้อความ (ไม่อ่านภาพสแกน) ใช้ '
    + status.provider_label + (status.local ? ' ประมวลผลในหน่วยงาน' : ' ซึ่งเป็นบริการภายนอก') + ' ตรวจข้อเท็จจริงกับต้นฉบับทุกครั้ง'));
  const confirm = sarabanEl('div', 'saraban-ai-confirm');
  confirm.hidden = true;
  const result = sarabanEl('div', 'saraban-ai-result');
  result.hidden = true;
  const request = {task: 'summarize', type: 'external', incoming_id: item.id};
  let prepared = null;

  const summarize = sarabanEl('button', 'btn icon-search', 'สรุปด้วยผู้ช่วย');
  summarize.type = 'button';
  summarize.addEventListener('click', async () => {
    summarize.disabled = true;
    const res = await sarabanPost('api/saraban/ai/prepare', request);
    summarize.disabled = false;
    if (!res.ok || !res.data) {
      NotificationManager.error(res.message || 'เตรียมข้อมูลไม่สำเร็จ');
      return;
    }
    prepared = res.data;
    const facts = sarabanEl('ul', 'saraban-ai-facts');
    facts.appendChild(sarabanEl('li', '', 'ส่งให้: ' + prepared.provider_label + (prepared.local ? ' (ประมวลผลในหน่วยงาน)' : ' (บริการภายนอก ข้อมูลออกนอกหน่วยงาน)')));
    if (prepared.redactions.length) {
      facts.appendChild(sarabanEl('li', '', 'ปกปิดก่อนส่ง: ' + prepared.redactions.map((r) => r.kind + ' ' + r.count + ' รายการ').join(', ')));
    }
    const warnings = sarabanEl('ul', 'saraban-ai-warnings');
    [...prepared.warnings, ...prepared.notes].forEach((text) => warnings.appendChild(sarabanEl('li', 'saraban-ai-warning', text)));
    warnings.hidden = !warnings.children.length;
    const preview = sarabanEl('pre', 'saraban-ai-preview', prepared.preview);
    const run = sarabanEl('button', 'btn btn-primary icon-send', 'ยืนยันส่ง');
    run.type = 'button';
    const cancel = sarabanEl('button', 'btn', 'ยกเลิก');
    cancel.type = 'button';
    cancel.addEventListener('click', () => {
      confirm.hidden = true;
      prepared = null;
    });
    run.addEventListener('click', async () => {
      run.disabled = true;
      run.textContent = 'กำลังรอผู้ช่วย…';
      const out = await sarabanPost('api/saraban/ai/run', Object.assign({token: prepared.token}, request));
      run.disabled = false;
      run.textContent = 'ยืนยันส่ง';
      if (!out.ok || !out.data) {
        NotificationManager.error(out.message || 'ผู้ช่วยทำงานไม่สำเร็จ');
        return;
      }
      confirm.hidden = true;
      const nodes = [sarabanEl('h4', '', 'สรุปโดยผู้ช่วย (ยังไม่ได้ตรวจ)'), sarabanEl('pre', 'saraban-ai-summary', out.data.summary)];
      if (out.data.actions.length) {
        const list = sarabanEl('ul');
        out.data.actions.forEach((text) => list.appendChild(sarabanEl('li', '', text)));
        nodes.push(sarabanEl('strong', '', 'สิ่งที่ต้องดำเนินการ'), list);
      }
      const warn = sarabanEl('ul', 'saraban-ai-warnings');
      [...out.data.warnings, ...out.data.questions].forEach((text) => warn.appendChild(sarabanEl('li', 'saraban-ai-warning', text)));
      if (warn.children.length) nodes.push(warn);
      result.replaceChildren(...nodes);
      result.hidden = false;
    });
    const actions = sarabanEl('div', 'saraban-actions');
    actions.append(run, cancel);
    confirm.replaceChildren(sarabanEl('h4', '', 'ข้อมูลที่จะส่งให้ผู้ช่วย'), facts, warnings, preview, actions);
    confirm.hidden = false;
  });

  const draft = sarabanEl('button', 'btn icon-edit', 'ร่างหนังสือตอบด้วยผู้ช่วย');
  draft.type = 'button';
  draft.title = 'เปิดหน้าร่างหนังสือภายนอก แล้วให้ผู้ช่วยเสนอข้อความตอบ คุณยืนยันข้อมูลที่จะส่งก่อนทุกครั้ง';
  draft.addEventListener('click', () => RouterManager.navigate('/saraban-edit?type=external&incoming=' + item.id));

  const row = sarabanEl('div', 'saraban-actions');
  row.append(summarize, draft);
  box.append(row, confirm, result);
  return box;
}

window.sarabanIncoming = function (element) {
  const refs = sarabanRefs(element);
  const state = {data: null, inputs: {}, key: '', detailId: Number(new URLSearchParams(window.location.search).get('id')) || 0};
  let searchTimer = null;

  const buildForm = () => {
    const data = state.data;
    const make = (name, type = 'text', max = 255) => {
      const input = document.createElement('input');
      input.type = type;
      input.name = name;
      if (type === 'text') input.maxLength = max;
      state.inputs[name] = input;
      return input;
    };
    const channel = sarabanSelect([{value: '', text: 'เลือกช่องทาง'}].concat(data.channels));
    const urgency = sarabanSelect(data.urgencies, 'normal');
    const access = sarabanSelect([{value: 'normal', text: 'ปกติ'}, {value: 'restricted', text: 'จำกัดเฉพาะผู้เกี่ยวข้อง'}], 'normal');
    const note = document.createElement('textarea');
    note.rows = 2;
    note.maxLength = 1000;
    Object.assign(state.inputs, {channel, urgency, access, note});
    const received = make('received_at', 'datetime-local');
    received.value = data.now;
    const refDate = make('ref_date', 'date');
    const due = make('due_date', 'date');
    refs.fields.replaceChildren(
      sarabanField('รับเมื่อ', received),
      sarabanField('ช่องทาง', channel),
      sarabanField('จาก', make('sender'), 'ส่วนราชการหรือบุคคลเจ้าของหนังสือ'),
      sarabanField('ที่', make('ref_no', 'text', 100), 'เลขที่หนังสือของผู้ส่ง'),
      sarabanField('ลงวันที่', refDate),
      sarabanField('เรื่อง', make('subject')),
      sarabanField('ถึง', make('recipient')),
      sarabanField('ความเร่งด่วน', urgency),
      sarabanField('กำหนดตอบ', due),
      sarabanField('ชั้นการเข้าถึง', access),
      sarabanField('หมายเหตุ', note)
    );
  };

  const openForm = () => {
    if (!refs.fields.childElementCount) buildForm();
    state.key = sarabanRequestKey();
    refs.duplicates.hidden = true;
    refs.confirmDuplicate.hidden = true;
    refs.form.hidden = false;
    refs.detail.hidden = true;
    state.inputs.channel.focus();
  };

  const closeForm = () => {
    refs.form.hidden = true;
    refs.form.reset();
    if (state.data && state.inputs.received_at) state.inputs.received_at.value = state.data.now;
  };

  const submit = async (allowDuplicate) => {
    const body = {request_key: state.key};
    Object.entries(state.inputs).forEach(([name, input]) => {
      body[name] = input.value;
    });
    if (allowDuplicate) body.allow_duplicate = 1;
    refs.submit.disabled = true;
    refs.confirmDuplicate.disabled = true;
    const result = await sarabanPost('api/saraban/incoming/receive', body);
    refs.submit.disabled = false;
    refs.confirmDuplicate.disabled = false;
    if (!result.ok || !result.data) {
      NotificationManager.error(result.message || 'ลงรับไม่สำเร็จ');
      return;
    }
    if (result.data.duplicate) {
      sarabanNotices(refs.duplicates, [result.message].concat(result.data.duplicates.map((item) =>
        'เลขรับ ' + item.receive_no + ' รับเมื่อ ' + sarabanWhen(item.received_at) + ' จาก ' + item.sender + ' เรื่อง ' + item.subject)));
      refs.confirmDuplicate.hidden = false;
      return;
    }
    NotificationManager.success(result.message || 'ลงรับแล้ว');
    closeForm();
    await load();
    showDetail(result.data.item.id);
  };

  const action = async (url, body, okMessage) => {
    const result = await sarabanPost(url, body);
    if (!result.ok || !result.data) {
      NotificationManager.error(result.message || 'บันทึกไม่สำเร็จ');
      return;
    }
    NotificationManager.success(result.message || okMessage);
    renderDetail(result.data);
    load();
  };

  const renderDetail = (detail) => {
    const item = detail.item;
    const nodes = [];
    const head = sarabanEl('div', 'saraban-detail-head');
    head.appendChild(sarabanEl('h2', '', 'เลขรับ ' + item.receive_no + ' ' + item.subject));
    const close = sarabanEl('button', 'btn', 'ปิด');
    close.type = 'button';
    close.addEventListener('click', () => {
      refs.detail.hidden = true;
      state.detailId = 0;
    });
    head.appendChild(close);
    nodes.push(head);
    const facts = [
      ['สถานะ', item.status_label + (item.overdue ? ' (เลยกำหนดตอบ)' : '')],
      ['รับเมื่อ', sarabanWhen(item.received_at) + ' ' + item.channel_label],
      ['จาก', item.sender],
      ['ที่', item.ref_no || ''],
      ['ลงวันที่', sarabanWhen(item.ref_date)],
      ['ถึง', item.recipient || ''],
      ['ความเร่งด่วน', item.urgency_label],
      ['ผู้รับผิดชอบ', item.assignee || 'ยังไม่มอบหมาย'],
      ['กำหนดตอบ', sarabanWhen(item.due_date)],
      ['ชั้นการเข้าถึง', item.access === 'restricted' ? 'จำกัดเฉพาะผู้เกี่ยวข้อง' : 'ปกติ']
    ];
    const dl = sarabanEl('dl', 'saraban-facts');
    facts.forEach(([label, value]) => dl.append(sarabanEl('dt', '', label), sarabanEl('dd', '', value)));
    nodes.push(dl);
    if (detail.reply) {
      const p = sarabanEl('p', '', 'หนังสือตอบ: ');
      p.appendChild(sarabanLink((detail.reply.doc_no ? detail.reply.doc_no + ' ' : '') + detail.reply.title + ' (' + detail.reply.status_label + ')', '/saraban-case?id=' + detail.reply.id));
      nodes.push(p);
    }

    // ไฟล์ (ภาพสแกนหนังสือรับ)
    nodes.push(sarabanEl('h3', '', 'ไฟล์'));
    const files = sarabanEl('ul', 'saraban-files');
    if (!detail.files.length) files.appendChild(sarabanEl('li', 'saraban-empty', 'ยังไม่มีไฟล์'));
    detail.files.forEach((file) => {
      const li = sarabanEl('li');
      li.appendChild(sarabanFileLink(file));
      li.appendChild(sarabanEl('span', 'saraban-hint', ' ' + sarabanSize(file.size)));
      if (detail.can_attach) {
        const remove = sarabanEl('button', 'btn btn-danger', 'ลบ');
        remove.type = 'button';
        remove.addEventListener('click', async () => {
          if (!window.confirm('ลบไฟล์ ' + file.name + '?')) return;
          const result = await sarabanPost('api/saraban/files/remove', {id: file.id});
          if (!result.ok) {
            NotificationManager.error(result.message || 'ลบไฟล์ไม่สำเร็จ');
            return;
          }
          showDetail(item.id);
        });
        li.appendChild(remove);
      }
      files.appendChild(li);
    });
    nodes.push(files);
    if (detail.can_attach) {
      const input = document.createElement('input');
      input.type = 'file';
      input.accept = '.pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx,.odt,.ods';
      const upload = sarabanEl('button', 'btn icon-upload', 'แนบไฟล์');
      upload.type = 'button';
      upload.addEventListener('click', async () => {
        if (!input.files[0]) {
          NotificationManager.error('กรุณาเลือกไฟล์');
          return;
        }
        const body = new FormData();
        body.append('incoming_id', String(item.id));
        body.append('file', input.files[0]);
        upload.disabled = true;
        const result = await sarabanPost('api/saraban/files/upload', body);
        upload.disabled = false;
        if (!result.ok) {
          NotificationManager.error(result.message || 'แนบไฟล์ไม่สำเร็จ');
          return;
        }
        NotificationManager.success(result.message || 'แนบไฟล์แล้ว');
        showDetail(item.id);
      });
      const row = sarabanEl('div', 'saraban-actions');
      row.append(input, upload);
      nodes.push(row);
    }

    // ผู้ช่วยงานเขียน: สรุปหนังสือรับ และเริ่มร่างหนังสือตอบ (เฟส 4)
    if (detail.ai && detail.ai.available) {
      nodes.push(sarabanEl('h3', '', 'ผู้ช่วยงานเขียน'));
      nodes.push(sarabanAiIncoming(item, detail.ai));
    }

    // มอบหมาย
    if (detail.can_assign) {
      const user = sarabanSelect([{value: '', text: 'เลือกผู้รับผิดชอบ'}].concat(detail.assignees.map((u) => ({value: u.id, text: u.name}))), item.assigned_to || '');
      const due = document.createElement('input');
      due.type = 'date';
      due.value = item.due_date || '';
      const note = document.createElement('input');
      note.maxLength = 255;
      const assign = sarabanEl('button', 'btn btn-primary', item.assigned_to ? 'มอบหมายใหม่' : 'มอบหมาย');
      assign.type = 'button';
      assign.addEventListener('click', () => {
        if (!user.value) {
          NotificationManager.error('กรุณาเลือกผู้รับผิดชอบ');
          return;
        }
        action('api/saraban/incoming/assign', {id: item.id, user_id: Number(user.value), due_date: due.value, note: note.value}, 'มอบหมายแล้ว');
      });
      const box = sarabanEl('div', 'saraban-org');
      box.append(sarabanField('ผู้รับผิดชอบ', user), sarabanField('กำหนดตอบ', due), sarabanField('คำสั่งการ', note));
      const row = sarabanEl('div', 'saraban-actions');
      row.appendChild(assign);
      nodes.push(sarabanEl('h3', '', 'มอบหมาย'), box, row);
    }

    // ปิดงาน
    if (detail.can_close) {
      const reply = document.createElement('input');
      reply.type = 'number';
      reply.min = '1';
      const note = document.createElement('input');
      note.maxLength = 1000;
      const done = sarabanEl('button', 'btn btn-primary', 'ปิดงาน');
      done.type = 'button';
      done.addEventListener('click', () => {
        if (!reply.value && note.value.trim().length < 3) {
          NotificationManager.error('ระบุหนังสือตอบ หรือบันทึกการดำเนินการอย่างน้อย 3 ตัวอักษร');
          return;
        }
        action('api/saraban/incoming/close', {id: item.id, reply_document_id: Number(reply.value) || 0, note: note.value}, 'ปิดงานแล้ว');
      });
      const box = sarabanEl('div', 'saraban-org');
      box.append(
        sarabanField('หนังสือตอบ (รหัสเอกสาร)', reply, 'ดูรหัสได้จากที่อยู่หน้าแฟ้มหนังสือ ?id='),
        sarabanField('บันทึกการดำเนินการ', note)
      );
      const row = sarabanEl('div', 'saraban-actions');
      row.appendChild(done);
      nodes.push(sarabanEl('h3', '', 'ปิดงาน'), box, row);
    }

    if (detail.can_cancel) {
      const cancel = sarabanEl('button', 'btn btn-danger', 'ยกเลิกเลขรับ');
      cancel.type = 'button';
      cancel.addEventListener('click', () => {
        const reason = window.prompt('เหตุผลที่ยกเลิก (เลขรับนี้จะไม่ถูกนำกลับมาใช้)', '');
        if (reason === null) return;
        if (reason.trim().length < 3) {
          NotificationManager.error('กรุณาระบุเหตุผลอย่างน้อย 3 ตัวอักษร');
          return;
        }
        action('api/saraban/incoming/cancel', {id: item.id, reason: reason.trim()}, 'ยกเลิกแล้ว');
      });
      const row = sarabanEl('div', 'saraban-actions');
      row.appendChild(cancel);
      nodes.push(row);
    }

    nodes.push(sarabanEl('h3', '', 'ประวัติ'));
    const history = sarabanEl('ol', 'saraban-history');
    detail.history.forEach((event) => {
      const li = sarabanEl('li');
      li.appendChild(sarabanEl('strong', '', event.label));
      li.appendChild(sarabanEl('span', '', ' ' + (event.actor || '') + ' ' + sarabanWhen(event.at)));
      if (event.reason) li.appendChild(sarabanEl('p', '', event.reason));
      history.appendChild(li);
    });
    nodes.push(history);
    refs.detail.replaceChildren(...nodes);
    refs.detail.hidden = false;
  };

  const showDetail = async (itemId) => {
    const result = await sarabanGet('api/saraban/incoming/view', {id: itemId});
    if (!result.ok || !result.data) {
      NotificationManager.error(result.message || 'เปิดรายการไม่ได้');
      return;
    }
    state.detailId = itemId;
    renderDetail(result.data);
    refs.detail.scrollIntoView({block: 'start', behavior: 'smooth'});
  };

  const renderList = () => {
    const items = state.data.items;
    if (!items.length) {
      refs.list.replaceChildren(sarabanEl('p', 'saraban-empty', 'ไม่มีหนังสือรับ'));
      return;
    }
    refs.list.replaceChildren(sarabanTable(['เลขรับ', 'รับเมื่อ', 'จาก', 'เรื่อง', 'ผู้รับผิดชอบ', 'สถานะ'], items.map((item) => {
      const open = sarabanEl('a', '', item.subject);
      open.href = '#';
      open.addEventListener('click', (event) => {
        event.preventDefault();
        showDetail(item.id);
      });
      return [item.receive_no, sarabanWhen(item.received_at), item.sender, open, item.assignee || '', item.status_label + (item.overdue ? ' เลยกำหนด' : '')];
    }), items.map((item) => [item.status === 'cancelled' ? 'is-cancelled' : '', item.overdue ? 'is-overdue' : ''].join(' ').trim())));
  };

  const load = async () => {
    const result = await sarabanGet('api/saraban/incoming', {status: refs.status.value, search: refs.search.value.trim()});
    if (!result.ok || !result.data) {
      sarabanNotices(refs.notices, [result.message || 'โหลดทะเบียนรับไม่สำเร็จ']);
      return;
    }
    sarabanNotices(refs.notices, []);
    const first = !state.data;
    state.data = result.data;
    if (first) {
      result.data.statuses.forEach((option) => {
        const el = sarabanEl('option', '', option.text);
        el.value = option.value;
        refs.status.appendChild(el);
      });
      refs.new.hidden = !result.data.can_receive;
    }
    renderList();
  };

  refs.new.addEventListener('click', openForm);
  refs.cancel.addEventListener('click', closeForm);
  refs.form.addEventListener('submit', (event) => {
    event.preventDefault();
    submit(false);
  });
  refs.confirmDuplicate.addEventListener('click', () => submit(true));
  refs.status.addEventListener('change', load);
  refs.search.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(load, 350);
  });

  load().then(() => {
    if (state.detailId) showDetail(state.detailId);
  });
};

/* ----- ทะเบียนส่งและคลัง ----- */

window.sarabanArchive = function (element) {
  const refs = sarabanRefs(element);
  let first = true;
  let timer = null;

  const load = async () => {
    const result = await sarabanGet('api/saraban/workflow/archive', {
      status: refs.status.value || '',
      year: refs.year.value || '',
      search: refs.search.value.trim()
    });
    if (!result.ok || !result.data) {
      sarabanNotices(refs.notices, [result.message || 'โหลดคลังไม่สำเร็จ']);
      return;
    }
    sarabanNotices(refs.notices, []);
    const data = result.data;
    if (first) {
      first = false;
      data.statuses.forEach((option) => {
        const el = sarabanEl('option', '', option.text);
        el.value = option.value;
        refs.status.appendChild(el);
      });
    }
    refs.scope.textContent = 'พบ ' + data.total + ' ฉบับ' + (data.total >= 500 ? ' (แสดง 500 ฉบับล่าสุด กรองเพิ่มเพื่อดูฉบับเก่า)' : '');
    if (!data.items.length) {
      refs.list.replaceChildren(sarabanEl('p', 'saraban-empty', 'ไม่พบหนังสือ'));
      return;
    }
    refs.list.replaceChildren(sarabanTable(['เลขที่', 'ลงวันที่', 'เรื่อง', 'ชนิด', 'เจ้าของเรื่อง', 'ขั้นตอน'], data.items.map((item) => [
      item.doc_no || '',
      sarabanWhen(item.doc_date),
      sarabanLink(item.title || '(ไม่มีชื่อเรื่อง)', '/saraban-case?id=' + item.id),
      item.type_label,
      item.owner,
      item.status_label
    ])));
  };

  const later = () => {
    clearTimeout(timer);
    timer = setTimeout(load, 350);
  };
  refs.status.addEventListener('change', load);
  refs.year.addEventListener('input', later);
  refs.search.addEventListener('input', later);
  load();
};
