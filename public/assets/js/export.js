'use strict';

// ============================================================================
// Excel (.xlsx) Workbook Export
// ============================================================================

function xml(text) {
  return esc(text).replace(/&#39;/g, '&apos;');
}

function sheet(rows) {
  const colName = (n) => {
    let s = '';
    while (n >= 0) {
      s = String.fromCharCode(65 + (n % 26)) + s;
      n = Math.floor(n / 26) - 1;
    }
    return s;
  };

  const body = rows.map((row, rowIndex) =>
    '<row r="' + (rowIndex + 1) + '">'
    + row.map((val, colIndex) => {
        const ref = colName(colIndex) + (rowIndex + 1);
        return typeof val === 'number'
          ? '<c r="' + ref + '"><v>' + round(val) + '</v></c>'
          : '<c r="' + ref + '" t="inlineStr"><is><t xml:space="preserve">' + xml(val) + '</t></is></c>';
      }).join('')
    + '</row>'
  ).join('');

  return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    + '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
    + body + '</sheetData></worksheet>';
}

function zip(files) {
  const enc = new TextEncoder();
  const parts = [];
  const central = [];
  let offset = 0;

  const crc32 = (data) => {
    let c = 0xffffffff;
    for (const byte of data) {
      c ^= byte;
      for (let k = 0; k < 8; k++) c = (c >>> 1) ^ ((c & 1) ? 0xedb88320 : 0);
    }
    return (c ^ 0xffffffff) >>> 0;
  };

  for (const [name, content] of Object.entries(files)) {
    const n = enc.encode(name);
    const d = enc.encode(content);
    const c = crc32(d);

    const localHeader = new Uint8Array(30);
    const lv = new DataView(localHeader.buffer);
    lv.setUint32(0, 0x04034b50, true);
    lv.setUint16(4, 20, true);
    lv.setUint32(14, c, true);
    lv.setUint32(18, d.length, true);
    lv.setUint32(22, d.length, true);
    lv.setUint16(26, n.length, true);
    parts.push(localHeader, n, d);

    const centralHeader = new Uint8Array(46);
    const cv = new DataView(centralHeader.buffer);
    cv.setUint32(0, 0x02014b50, true);
    cv.setUint16(4, 20, true);
    cv.setUint16(6, 20, true);
    cv.setUint32(16, c, true);
    cv.setUint32(20, d.length, true);
    cv.setUint32(24, d.length, true);
    cv.setUint16(28, n.length, true);
    cv.setUint32(42, offset, true);
    central.push(centralHeader, n);

    offset += localHeader.length + n.length + d.length;
  }

  const end = new Uint8Array(22);
  const ev = new DataView(end.buffer);
  const centralSize = central.reduce((a, b) => a + b.length, 0);
  const fileCount = Object.keys(files).length;
  ev.setUint32(0, 0x06054b50, true);
  ev.setUint16(8, fileCount, true);
  ev.setUint16(10, fileCount, true);
  ev.setUint32(12, centralSize, true);
  ev.setUint32(16, offset, true);

  return new Blob([...parts, ...central, end], {
    type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  });
}

function safeFilePart(value) {
  return String(value).replace(/[^\p{L}\p{N}._-]+/gu, '-').replace(/^-+|-+$/g, '').slice(0, 100) || 'Project';
}

function exportWorkbook() {
  if (!hasSummaryProject()) { toast('Select a project before exporting.'); return; }

  const rs = summaryReports();
  const g = groups(rs);
  const s = sum(rs);

  const wageSheet = [
    ['Period', 'Worker ID', 'Worker', 'Project', 'Days worked', 'Tasks', 'Regular hours', 'OT hours', 'Basic wages (RM)', 'OT wages (RM)', 'Total wages (RM)'],
    ...g.map((a) => [filters.month, a.w.id, a.w.name, filters.project, a.days, a.tasks, a.n, a.o, a.basic, a.ot, a.total]),
    [filters.month, 'TOTAL', '', filters.project, g.reduce((a, b) => a + b.days, 0), s.tasks, s.n, s.o, s.basic, s.ot, s.total],
  ];

  const detailSheet = [
    ['Report ID', 'Date', 'Worker ID', 'Worker', 'Project', 'PIC', 'Start', 'End', 'Category', 'Subcategory', 'Description', 'Status / remarks', 'Type', 'Hours', 'Rate (RM/h)', 'Photos', 'Wages (RM)'],
    ...g.flatMap((a) => activityRows(a.entries)).map(({ r, t, w }) => [
      r.id, r.date, r.worker, w.name, r.project, r.pic, t.start, t.end,
      t.category, t.type, t.detail, t.remarks, t.ot ? 'Overtime' : 'Regular',
      dur(t.start, t.end), t.ot ? r.otRate : r.rate, (t.photos || []).length,
      t.wage ?? round(dur(t.start, t.end) * (t.ot ? r.otRate : r.rate)),
    ]),
  ];

  const workSheet = [
    ['Period', 'Project', 'Category', 'Task entries', 'Hours'],
    ...categoryBreakdown(rs).map(([c, x]) => [filters.month, filters.project, c, x.c, x.h]),
  ];

  const sheets = [['Monthly wages', wageSheet], ['Daily task details', detailSheet], ['Work summary', workSheet]];
  const ns = 'http://schemas.openxmlformats.org';
  const files = {
    '[Content_Types].xml': '<?xml version="1.0"?><Types xmlns="' + ns + '/package/2006/content-types">'
      + '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
      + '<Default Extension="xml" ContentType="application/xml"/>'
      + '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
      + sheets.map((_, i) => '<Override PartName="/xl/worksheets/sheet' + (i + 1) + '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>').join('')
      + '</Types>',
    '_rels/.rels': '<?xml version="1.0"?><Relationships xmlns="' + ns + '/package/2006/relationships">'
      + '<Relationship Id="rId1" Type="' + ns + '/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
    'xl/workbook.xml': '<?xml version="1.0"?><workbook xmlns="' + ns + '/spreadsheetml/2006/main" xmlns:r="' + ns + '/officeDocument/2006/relationships"><sheets>'
      + sheets.map(([name], i) => '<sheet name="' + xml(name) + '" sheetId="' + (i + 1) + '" r:id="rId' + (i + 1) + '"/>').join('')
      + '</sheets></workbook>',
    'xl/_rels/workbook.xml.rels': '<?xml version="1.0"?><Relationships xmlns="' + ns + '/package/2006/relationships">'
      + sheets.map((_, i) => '<Relationship Id="rId' + (i + 1) + '" Type="' + ns + '/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' + (i + 1) + '.xml"/>').join('')
      + '</Relationships>',
  };

  sheets.forEach(([, rows], i) => { files['xl/worksheets/sheet' + (i + 1) + '.xml'] = sheet(rows); });

  const url = URL.createObjectURL(zip(files));
  const link = document.createElement('a');
  link.href = url;
  link.download = 'SiteWage-' + safeFilePart(filters.project) + '-' + filters.month
    + (filters.worker ? '-' + safeFilePart(filters.worker) : '') + '.xlsx';
  link.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
  toast('Project Excel workbook exported.');
}
