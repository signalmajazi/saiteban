#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
ساخت PDF راهنمای نصب و استفاده از افزونهٔ سایت‌بان (راست‌به‌چپ، فارسی).

مسیر کار: python-docx → DOCX → LibreOffice → PDF، با فهرست دستی دو مرحله‌ای
(شمارهٔ صفحه‌ها بعد از تبدیل اول با pdftotext استخراج و در ساخت دوم جایگذاری می‌شود).
"""
import os
import re
import subprocess
import sys
import xml.etree.ElementTree as ET

from docx import Document
from docx.enum.section import WD_SECTION
from docx.enum.table import WD_CELL_VERTICAL_ALIGNMENT, WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH, WD_TAB_ALIGNMENT, WD_TAB_LEADER
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, RGBColor

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from guide_content import BLOCKS  # noqa: E402

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT_DIR = os.path.join(ROOT, 'outputs')
ASSETS = os.path.join(OUT_DIR, 'assets')
DOCX_PATH = os.path.join(ASSETS, 'saiteban-install-guide-fa.docx')
PDF_PATH = os.path.join(OUT_DIR, 'saiteban-install-guide-fa.pdf')
COVER_IMG = os.path.join(ASSETS, 'saiteban-guide-cover.png')

FONT = 'Vazirmatn'
NAVY = '17324D'
ACCENT = '2A66A8'
TEXT = '1F2933'
MUTED = '5B6B7C'
BORDER = 'D3DCE6'

CONTENT_W = 16.6  # cm
PAGE_W, PAGE_H = 21.0, 29.7
MARGIN_TB = 2.2
MARGIN_LR = 2.2

FA_DIGITS = '۰۱۲۳۴۵۶۷۸۹'


def fa(n):
    return ''.join(FA_DIGITS[int(c)] if c.isdigit() else c for c in str(n))


# --------------------------------------------------------------------------- XML helpers
ORDER_PPR = [
    'w:pStyle', 'w:keepNext', 'w:keepLines', 'w:pageBreakBefore', 'w:framePr', 'w:widowControl',
    'w:numPr', 'w:suppressLineNumbers', 'w:pBdr', 'w:shd', 'w:tabs', 'w:suppressAutoHyphens',
    'w:kinsoku', 'w:wordWrap', 'w:overflowPunct', 'w:topLinePunct', 'w:autoSpaceDE', 'w:autoSpaceDN',
    'w:bidi', 'w:adjustRightInd', 'w:snapToGrid', 'w:spacing', 'w:ind', 'w:contextualSpacing',
    'w:mirrorIndents', 'w:suppressOverlap', 'w:jc', 'w:textDirection', 'w:textAlignment',
    'w:textboxTightWrap', 'w:outlineLvl', 'w:divId', 'w:cnfStyle', 'w:rPr', 'w:sectPr', 'w:pPrChange',
]
ORDER_TCPR = [
    'w:cnfStyle', 'w:tcW', 'w:gridSpan', 'w:hMerge', 'w:vMerge', 'w:tcBorders', 'w:shd', 'w:noWrap',
    'w:tcMar', 'w:textDirection', 'w:tcFitText', 'w:vAlign', 'w:hideMark',
]
ORDER_TBLPR = [
    'w:tblStyle', 'w:tblpPr', 'w:tblOverlap', 'w:bidiVisual', 'w:tblStyleRowBandSize',
    'w:tblStyleColBandSize', 'w:tblW', 'w:jc', 'w:tblCellSpacing', 'w:tblInd', 'w:tblBorders',
    'w:shd', 'w:tblLayout', 'w:tblCellMar', 'w:tblLook',
]
ORDER_TRPR = ['w:cnfStyle', 'w:divId', 'w:gridBefore', 'w:gridAfter', 'w:wBefore', 'w:wAfter',
              'w:cantSplit', 'w:trHeight', 'w:tblHeader', 'w:tblCellSpacing', 'w:jc', 'w:hidden']
ORDER_SECTPR = [
    'w:footnotePr', 'w:endnotePr', 'w:type', 'w:pgSz', 'w:pgMar', 'w:paperSrc', 'w:pgBorders',
    'w:lnNumType', 'w:pgNumType', 'w:cols', 'w:formProt', 'w:vAlign', 'w:noEndnote', 'w:titlePg',
    'w:textDirection', 'w:bidi', 'w:rtlGutter', 'w:docGrid', 'w:printerSettings', 'w:sectPrChange',
]


def put_ordered(parent, child, order):
    """درج child در parent با رعایت ترتیب طرح‌وارهٔ OOXML."""
    tag = child.tag
    idx = next((i for i, t in enumerate(order) if qn(t) == tag), None)
    if idx is None:
        parent.append(child)
        return child
    for existing in list(parent):
        eidx = next((i for i, t in enumerate(order) if qn(t) == existing.tag), None)
        if eidx is not None and eidx > idx:
            existing.addprevious(child)
            return child
    parent.append(child)
    return child


def el(tag, **attrs):
    e = OxmlElement(tag)
    for k, v in attrs.items():
        e.set(qn(k), str(v))
    return e


def set_bidi(p):
    pPr = p._p.get_or_add_pPr()
    if pPr.find(qn('w:bidi')) is None:
        put_ordered(pPr, el('w:bidi'), ORDER_PPR)


def p_border(p, side='bottom', color=ACCENT, sz=8, space=4):
    pPr = p._p.get_or_add_pPr()
    bdr = pPr.find(qn('w:pBdr'))
    if bdr is None:
        bdr = el('w:pBdr')
        put_ordered(pPr, bdr, ORDER_PPR)
    bdr.append(el('w:' + side, **{'w:val': 'single', 'w:sz': sz, 'w:space': space, 'w:color': color}))


def p_shading(p, color):
    pPr = p._p.get_or_add_pPr()
    put_ordered(pPr, el('w:shd', **{'w:val': 'clear', 'w:color': 'auto', 'w:fill': color}), ORDER_PPR)


def style_run(r, size=10.5, bold=False, color=TEXT, rtl=True, font=FONT, italic=False):
    r.font.name = font
    r.font.size = Pt(size)
    r.font.bold = bold
    r.font.italic = italic
    r.font.color.rgb = RGBColor.from_string(color)
    rPr = r._r.get_or_add_rPr()
    rFonts = rPr.find(qn('w:rFonts'))
    if rFonts is None:
        rFonts = el('w:rFonts')
        rPr.insert(0, rFonts)
    for a in ('w:asciiTheme', 'w:hAnsiTheme', 'w:eastAsiaTheme', 'w:cstheme'):
        if rFonts.get(qn(a)) is not None:
            del rFonts.attrib[qn(a)]
    for a in ('w:ascii', 'w:hAnsi', 'w:cs', 'w:eastAsia'):
        rFonts.set(qn(a), font)
    for tag in ('w:bCs', 'w:szCs', 'w:rtl', 'w:lang'):
        old = rPr.find(qn(tag))
        if old is not None:
            rPr.remove(old)
    if bold:
        rPr.append(el('w:bCs', **{'w:val': '1'}))
    rPr.append(el('w:szCs', **{'w:val': str(int(round(size * 2)))}))
    if rtl:
        rPr.append(el('w:rtl', **{'w:val': '1'}))
    rPr.append(el('w:lang', **{'w:val': 'en-US', 'w:bidi': 'fa-IR'}))
    return r


def add_rich(p, text, size=10.5, color=TEXT, bold=False, font=FONT, rtl=True):
    """متن با نشانه‌گذاری **پررنگ**."""
    parts = str(text).split('**')
    for i, part in enumerate(parts):
        if not part:
            continue
        r = p.add_run(part)
        style_run(r, size=size, bold=(bold or i % 2 == 1), color=color, font=font, rtl=rtl)
    return p


def add_par(container, text='', align=WD_ALIGN_PARAGRAPH.JUSTIFY, size=10.5, bold=False, color=TEXT,
            before=0, after=4, line=1.38, keep_next=False, style=None, font=FONT, rtl=True,
            right_ind=0.0, first_ind=0.0, left_ind=0.0, page_break=False, page_break_before=False):
    p = container.add_paragraph(style=style) if style else container.add_paragraph()
    set_bidi(p)
    pf = p.paragraph_format
    pf.alignment = align
    pf.space_before = Pt(before)
    pf.space_after = Pt(after)
    pf.line_spacing = line
    pf.keep_with_next = keep_next
    if right_ind:
        pf.right_indent = Cm(right_ind)
    if left_ind:
        pf.left_indent = Cm(left_ind)
    if first_ind:
        pf.first_line_indent = Cm(first_ind)
    if page_break:
        pf.page_break_before = True
    if text:
        add_rich(p, text, size=size, color=color, bold=bold, font=font, rtl=rtl)
    return p


def add_bullets(doc, items, numbered=False):
    for i, item in enumerate(items, 1):
        p = doc.add_paragraph()
        set_bidi(p)
        pf = p.paragraph_format
        pf.alignment = WD_ALIGN_PARAGRAPH.JUSTIFY
        pf.right_indent = Cm(0.55)
        pf.first_line_indent = Cm(-0.5)
        pf.space_before = Pt(0)
        pf.space_after = Pt(2.5)
        pf.line_spacing = 1.34
        marker = (fa(i) + '.') if numbered else '•'
        r = p.add_run(marker + '\u00a0\u00a0')
        style_run(r, size=10.5, bold=True, color=ACCENT)
        add_rich(p, item, size=10.5, color=TEXT)


# --------------------------------------------------------------------------- tables
def table_setup(table, widths, border_color=BORDER, inside=True, vmar=70):
    tbl = table._tbl
    tblPr = tbl.tblPr
    put_ordered(tblPr, el('w:bidiVisual'), ORDER_TBLPR)
    put_ordered(tblPr, el('w:tblW', **{'w:w': '5000', 'w:type': 'pct'}), ORDER_TBLPR)
    put_ordered(tblPr, el('w:jc', **{'w:val': 'right'}), ORDER_TBLPR)
    put_ordered(tblPr, el('w:tblLayout', **{'w:type': 'fixed'}), ORDER_TBLPR)
    b = el('w:tblBorders')
    for side in ('top', 'left', 'bottom', 'right'):
        b.append(el('w:' + side, **{'w:val': 'single', 'w:sz': '4', 'w:space': '0', 'w:color': border_color}))
    for side in ('insideH', 'insideV'):
        if inside:
            b.append(el('w:' + side, **{'w:val': 'single', 'w:sz': '4', 'w:space': '0', 'w:color': border_color}))
        else:
            b.append(el('w:' + side, **{'w:val': 'nil'}))
    put_ordered(tblPr, b, ORDER_TBLPR)
    mar = el('w:tblCellMar')
    mar.append(el('w:top', **{'w:w': str(vmar), 'w:type': 'dxa'}))
    mar.append(el('w:left', **{'w:w': '110', 'w:type': 'dxa'}))
    mar.append(el('w:bottom', **{'w:w': str(vmar), 'w:type': 'dxa'}))
    mar.append(el('w:right', **{'w:w': '110', 'w:type': 'dxa'}))
    put_ordered(tblPr, mar, ORDER_TBLPR)
    # widths
    table.autofit = False
    for i, w in enumerate(widths):
        table.columns[i].width = Cm(w)
    for row in table.rows:
        trPr = row._tr.get_or_add_trPr()
        put_ordered(trPr, el('w:cantSplit'), ORDER_TRPR)
        for i, cell in enumerate(row.cells):
            cell.width = Cm(widths[i])
    return table


def cell_shade(cell, color):
    tcPr = cell._tc.get_or_add_tcPr()
    put_ordered(tcPr, el('w:shd', **{'w:val': 'clear', 'w:color': 'auto', 'w:fill': color}), ORDER_TCPR)


def cell_text(cell, text, size=9.5, bold=False, color=TEXT, align=WD_ALIGN_PARAGRAPH.RIGHT, after=0, line=1.28):
    cell.vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.CENTER
    p = cell.paragraphs[0]
    set_bidi(p)
    pf = p.paragraph_format
    pf.alignment = align
    pf.space_before = Pt(0)
    pf.space_after = Pt(after)
    pf.line_spacing = line
    add_rich(p, text, size=size, bold=bold, color=color)
    return p


def add_table(doc, title, headers, rows, widths, small=False, keep=False):
    if title:
        tp = add_par(doc, title, align=WD_ALIGN_PARAGRAPH.RIGHT, size=9.5, bold=True, color=NAVY,
                     before=6, after=3, keep_next=True)
    table = doc.add_table(rows=1 + len(rows), cols=len(headers))
    table.alignment = WD_TABLE_ALIGNMENT.CENTER
    table_setup(table, widths, vmar=(40 if small else 70))
    # header
    hdr = table.rows[0]
    put_ordered(hdr._tr.get_or_add_trPr(), el('w:tblHeader'), ORDER_TRPR)
    for i, h in enumerate(headers):
        c = hdr.cells[i]
        cell_shade(c, NAVY)
        cell_text(c, h, size=9.5, bold=True, color='FFFFFF')
    body_size = 8.8 if small else 9.3
    for ri, row in enumerate(rows):
        tr = table.rows[ri + 1]
        for ci, val in enumerate(row):
            c = tr.cells[ci]
            if ri % 2 == 1:
                cell_shade(c, 'F2F5F9')
            cell_text(c, val, size=body_size, bold=(ci == 0 and len(headers) == 2 and False),
                      color=TEXT, align=WD_ALIGN_PARAGRAPH.RIGHT)
    if keep and len(table.rows) > 1:
        for row in table.rows[:-1]:
            for cell in row.cells:
                for p in cell.paragraphs:
                    p.paragraph_format.keep_with_next = True
    sp = add_par(doc, '', after=2, size=4, line=1.0)
    sp.paragraph_format.space_after = Pt(5)
    return table


def add_box(doc, kind, title, text):
    if kind == 'note':
        fill, edge, title_color, default = 'EEF5FC', 'B7D2EC', ACCENT, 'نکته'
    else:
        fill, edge, title_color, default = 'FDF4E7', 'EBCB9D', '9A5600', 'هشدار'
    t = doc.add_table(rows=1, cols=1)
    t.alignment = WD_TABLE_ALIGNMENT.CENTER
    table_setup(t, [CONTENT_W], border_color=edge, inside=False)
    c = t.rows[0].cells[0]
    cell_shade(c, fill)
    c.vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.CENTER
    p = c.paragraphs[0]
    set_bidi(p)
    p.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.RIGHT
    p.paragraph_format.space_before = Pt(1)
    p.paragraph_format.space_after = Pt(1.5)
    p.paragraph_format.line_spacing = 1.3
    r = p.add_run((default + ' — ') if title else default)
    style_run(r, size=9.8, bold=True, color=title_color)
    if title:
        add_rich(p, title, size=9.8, bold=True, color=title_color)
    p2 = c.add_paragraph()
    set_bidi(p2)
    p2.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.JUSTIFY
    p2.paragraph_format.space_before = Pt(0)
    p2.paragraph_format.space_after = Pt(1)
    p2.paragraph_format.line_spacing = 1.35
    add_rich(p2, text, size=9.6, color=TEXT)
    sp = add_par(doc, '', after=2, size=4, line=1.0)
    sp.paragraph_format.space_after = Pt(5)
    return t


def add_image(doc, rel_path, caption, width_cm):
    path = os.path.join(ROOT, rel_path)
    p = doc.add_paragraph()
    set_bidi(p)
    p.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.CENTER
    p.paragraph_format.space_before = Pt(4)
    p.paragraph_format.space_after = Pt(2)
    p.paragraph_format.keep_with_next = True
    p.add_run().add_picture(path, width=Cm(width_cm))
    cp = add_par(doc, caption, align=WD_ALIGN_PARAGRAPH.CENTER, size=8.6, color=MUTED, after=8, line=1.2)


def add_code(doc, text):
    t = doc.add_table(rows=1, cols=1)
    t.alignment = WD_TABLE_ALIGNMENT.CENTER
    table_setup(t, [CONTENT_W], border_color='DCE1E7', inside=False)
    c = t.rows[0].cells[0]
    cell_shade(c, 'F4F6F8')
    c.vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.CENTER
    lines = str(text).split('\n')
    for i, line in enumerate(lines):
        p = c.paragraphs[0] if i == 0 else c.add_paragraph()
        p.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.LEFT
        p.paragraph_format.space_before = Pt(0)
        p.paragraph_format.space_after = Pt(0)
        p.paragraph_format.line_spacing = 1.25
        pPr = p._p.get_or_add_pPr()
        put_ordered(pPr, el('w:bidi', **{'w:val': '0'}), ORDER_PPR)
        r = p.add_run(line)
        style_run(r, size=9.5, color='1B3A57', rtl=False, font='DejaVu Sans Mono')
    sp = add_par(doc, '', after=2, size=4, line=1.0)
    sp.paragraph_format.space_after = Pt(4)


# --------------------------------------------------------------------------- styles / sections
def fix_rfonts(rPr):
    rFonts = rPr.find(qn('w:rFonts'))
    if rFonts is None:
        rFonts = el('w:rFonts')
        rPr.insert(0, rFonts)
    for a in ('w:asciiTheme', 'w:hAnsiTheme', 'w:eastAsiaTheme', 'w:cstheme'):
        if rFonts.get(qn(a)) is not None:
            del rFonts.attrib[qn(a)]
    for a in ('w:ascii', 'w:hAnsi', 'w:cs', 'w:eastAsia'):
        rFonts.set(qn(a), FONT)


def setup_styles(doc):
    st = doc.styles['Normal']
    st.font.name = FONT
    st.font.size = Pt(10.5)
    st.font.color.rgb = RGBColor.from_string(TEXT)
    rPr = st.element.get_or_add_rPr()
    fix_rfonts(rPr)
    rPr.append(el('w:szCs', **{'w:val': '21'}))
    rPr.append(el('w:lang', **{'w:val': 'en-US', 'w:bidi': 'fa-IR'}))
    st.paragraph_format.space_after = Pt(4)
    st.paragraph_format.line_spacing = 1.38

    for name, size, color, before, after in (
        ('Heading 1', 19.5, NAVY, 0, 12),
        ('Heading 2', 13.5, ACCENT, 13, 5),
    ):
        s = doc.styles[name]
        s.font.name = FONT
        s.font.size = Pt(size)
        s.font.bold = True
        s.font.italic = False
        s.font.color.rgb = RGBColor.from_string(color)
        rPr = s.element.get_or_add_rPr()
        fix_rfonts(rPr)
        old = rPr.find(qn('w:szCs'))
        if old is not None:
            rPr.remove(old)
        rPr.append(el('w:szCs', **{'w:val': str(int(size * 2))}))
        rPr.append(el('w:bCs', **{'w:val': '1'}))
        pf = s.paragraph_format
        pf.space_before = Pt(before)
        pf.space_after = Pt(after)
        pf.keep_with_next = True
        pf.line_spacing = 1.12


def setup_section(sec, cover=False):
    sec.page_width = Cm(PAGE_W)
    sec.page_height = Cm(PAGE_H)
    if cover:
        sec.top_margin = Cm(0)
        sec.bottom_margin = Cm(0)
        sec.left_margin = Cm(0)
        sec.right_margin = Cm(0)
        sec.header_distance = Cm(0)
        sec.footer_distance = Cm(0)
    else:
        sec.top_margin = Cm(MARGIN_TB)
        sec.bottom_margin = Cm(MARGIN_TB - 0.2)
        sec.left_margin = Cm(MARGIN_LR)
        sec.right_margin = Cm(MARGIN_LR)
        sec.header_distance = Cm(1.0)
        sec.footer_distance = Cm(0.9)
    sectPr = sec._sectPr
    put_ordered(sectPr, el('w:bidi'), ORDER_SECTPR)
    put_ordered(sectPr, el('w:rtlGutter', **{'w:val': '0'}), ORDER_SECTPR)


def add_page_field(p, size=8.5, color=MUTED):
    def fld(t, text=None):
        r = p.add_run()
        style_run(r, size=size, color=color, rtl=False)
        if t == 'instr':
            it = el('w:instrText', **{'xml:space': 'preserve'})
            it.text = text
            r._r.append(it)
        else:
            r._r.append(el('w:fldChar', **{'w:fldCharType': t}))
    fld('begin')
    fld('instr', ' PAGE ')
    fld('separate')
    r = p.add_run('1')
    style_run(r, size=size, color=color, rtl=False)
    fld('end')


def setup_header_footer(sec):
    sec.header.is_linked_to_previous = False
    sec.footer.is_linked_to_previous = False
    hp = sec.header.paragraphs[0]
    set_bidi(hp)
    hp.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.RIGHT
    hp.paragraph_format.space_after = Pt(0)
    r = hp.add_run('راهنمای نصب و استفاده از افزونهٔ ')
    style_run(r, size=8.3, color=MUTED)
    r = hp.add_run('سایت‌بان')
    style_run(r, size=8.3, bold=True, color=NAVY)
    r = hp.add_run('  —  نسخهٔ ۲.۱۹.۰')
    style_run(r, size=8.3, color=MUTED)
    p_border(hp, 'bottom', color='D3DCE6', sz=4, space=4)

    fp = sec.footer.paragraphs[0]
    set_bidi(fp)
    fp.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.CENTER
    fp.paragraph_format.space_before = Pt(0)
    r = fp.add_run('صفحهٔ ')
    style_run(r, size=8.5, color=MUTED)
    add_page_field(fp)


# --------------------------------------------------------------------------- TOC / pages
def norm(s):
    s = str(s)
    s = re.sub(r'[\u200e\u200f\u202a-\u202e\u2066-\u2069\u00ad]', '', s)
    s = s.replace('\u200c', ' ')
    s = s.replace('ي', 'ی').replace('ك', 'ک').replace('ۀ', 'ه')
    s = re.sub(r'[\u064b-\u065f]', '', s)
    s = re.sub(r'\s+', ' ', s)
    return s.strip()


def collect_headings(blocks):
    out = []
    for b in blocks:
        if b[0] == 'h1':
            out.append((1, b[1]))
        elif b[0] == 'h2':
            out.append((2, b[1]))
    return out


def add_toc(doc, headings, pages):
    tp = doc.add_paragraph()
    set_bidi(tp)
    tp.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.RIGHT
    tp.paragraph_format.space_before = Pt(0)
    tp.paragraph_format.space_after = Pt(14)
    tp.paragraph_format.line_spacing = 1.1
    r = tp.add_run('فهرست مطالب')
    style_run(r, size=21, bold=True, color=NAVY)
    p_border(tp, 'bottom', color=ACCENT, sz=12, space=6)

    for (level, text), page in zip(headings, pages):
        p = doc.add_paragraph()
        set_bidi(p)
        pf = p.paragraph_format
        pf.alignment = WD_ALIGN_PARAGRAPH.RIGHT
        pf.space_before = Pt(4 if level == 1 else 0)
        pf.space_after = Pt(0)
        pf.line_spacing = 1.22
        pf.keep_with_next = False
        pf.tab_stops.add_tab_stop(Cm(CONTENT_W - 0.05), WD_TAB_ALIGNMENT.RIGHT, WD_TAB_LEADER.DOTS)
        if level == 2:
            r = p.add_run('◦  ')
            style_run(r, size=9.5, color='8AA4BF')
            add_rich(p, text, size=9.8, color=TEXT)
        else:
            add_rich(p, text, size=10.6, bold=True, color=NAVY)
        r = p.add_run('\t' + (fa(page) if page else ''))
        style_run(r, size=10.2 if level == 1 else 9.6, bold=(level == 1), color=NAVY if level == 1 else MUTED, rtl=False)
    pb = doc.add_paragraph()
    pb.paragraph_format.space_after = Pt(0)


def _compact(s):
    """مقایسهٔ مقاوم برای متن دوجهته: فقط حروف، بدون فاصله/نشانه/رقم."""
    s = norm(s)
    s = re.sub(r'[0-9\u06f0-\u06f9\u0660-\u0669]', '', s)
    s = re.sub(r'[^\w\s]', '', s, flags=re.UNICODE)
    s = re.sub(r'[\s_]+', '', s)
    return s


def _toc_last_index(pdf_path):
    """ایندکس آخرین صفحهٔ فهرست (۰ برای جلد)."""
    raw = subprocess.run(['pdftotext', '-layout', pdf_path, '-'], capture_output=True, text=True, check=True).stdout
    pages = raw.split('\f')
    if pages and not pages[-1].strip():
        pages = pages[:-1]
    last = 0
    for i, pg in enumerate(pages):
        if any(re.search(r'\.{8,}', norm(l)) for l in pg.splitlines()):
            last = i
    return last


def _heading_pages_xml(pdf_path, headings):
    """شمارهٔ صفحهٔ سرعنوان‌ها را از اندازهٔ قلم در خروجی XML تشخیص می‌دهد.
    خروجی: فهرست صفحه‌های نمایشی، یا None اگر توالی با محتوا نخواند."""
    try:
        out = subprocess.run(['pdftohtml', '-xml', '-i', '-zoom', '1', '-stdout', pdf_path],
                             capture_output=True, text=True, check=True).stdout
        root = ET.fromstring(out[out.index('<pdf2xml'):])
    except Exception:
        return None
    last_toc = _toc_last_index(pdf_path)
    fonts = {}
    seq = []
    for page in root.findall('page'):
        pno = int(page.get('number'))
        for f in page.findall('fontspec'):
            fonts[f.get('id')] = float(f.get('size'))
        if pno <= last_toc + 1:  # صفحه‌های جلد و فهرست
            continue
        lines = {}
        for t in page.findall('text'):
            try:
                line = round(int(float(t.get('top'))) / 3)
            except (TypeError, ValueError):
                continue
            lines.setdefault(line, []).append(fonts.get(t.get('font'), 0))
        for key in sorted(lines):
            mx = max(lines[key])
            if mx >= 15:
                seq.append((pno, 1))
            elif 12.4 <= mx < 15:
                seq.append((pno, 2))
    if [l for _, l in seq] != [l for l, _ in headings]:
        return None
    return [pno - 1 for pno, _ in seq]  # صفحهٔ ۱ جلد است → نمایشی = pno - 1


def extract_heading_pages(pdf_path, headings):
    """شمارهٔ صفحهٔ نمایشی (از ۱ برای صفحهٔ فهرست) هر سرعنوان را پیدا می‌کند."""
    xml_pages = _heading_pages_xml(pdf_path, headings)
    if xml_pages is not None:
        return xml_pages
    raw = subprocess.run(['pdftotext', '-layout', pdf_path, '-'], capture_output=True, text=True, check=True).stdout
    pages = raw.split('\f')
    if pages and not pages[-1].strip():
        pages = pages[:-1]
    norm_lines = [[norm(l) for l in pg.splitlines() if l.strip()] for pg in pages]
    compact_lines = [[_compact(l) for l in pg.splitlines() if l.strip()] for pg in pages]
    # صفحه‌های فهرست: خطی با نقطه‌چین طولانی دارند
    last_toc = 0
    for i, lines in enumerate(norm_lines):
        if any(re.search(r'\.{8,}', l) for l in lines):
            last_toc = i
    start = last_toc + 1
    result = []
    cursor = start
    for level, text in headings:
        target = _compact(text)
        found = None
        for pi in range(cursor, len(compact_lines)):
            if any(l == target for l in compact_lines[pi]):
                found = pi
                break
        if found is None:
            for pi in range(cursor, len(compact_lines)):
                if any(target and target in l for l in compact_lines[pi]):
                    found = pi
                    break
        if found is None:
            found = cursor
        cursor = found
        result.append(found)  # 0-based PDF page; cover = index 0 → displayed page = found
    return result


# --------------------------------------------------------------------------- build
def build(pages=None):
    doc = Document()
    setup_styles(doc)
    doc.core_properties.title = 'راهنمای نصب و استفاده از افزونهٔ سایت‌بان — نسخهٔ ۲.۱۹.۰'
    doc.core_properties.author = 'سایت‌بان | Siteban'
    doc.core_properties.subject = 'راهنمای نصب افزونه و کار با اپلیکیشن سایت‌بان برای وردپرس'
    doc.core_properties.language = 'fa-IR'

    sec1 = doc.sections[0]
    setup_section(sec1, cover=True)
    cp = doc.paragraphs[0] if doc.paragraphs else doc.add_paragraph()
    # بدون bidi: در حالت راست‌به‌چپ، LibreOffice تصویر تمام‌صفحه را کمی به چپ می‌برد
    cp.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.CENTER
    cp.paragraph_format.space_before = Pt(0)
    cp.paragraph_format.space_after = Pt(0)
    cp.paragraph_format.line_spacing = 1.0
    cp.paragraph_format.left_indent = Cm(0)
    cp.paragraph_format.right_indent = Cm(0)
    cp.add_run().add_picture(COVER_IMG, width=Cm(PAGE_W), height=Cm(PAGE_H))

    sec2 = doc.add_section(WD_SECTION.NEW_PAGE)
    setup_section(sec2, cover=False)
    setup_header_footer(sec2)
    pg = put_ordered(sec2._sectPr, el('w:pgNumType', **{'w:start': '1'}), ORDER_SECTPR)

    headings = collect_headings(BLOCKS)
    if pages is None:
        pages = [0] * len(headings)
    add_toc(doc, headings, pages)

    first_h1 = True
    for block in BLOCKS:
        kind = block[0]
        if kind == 'h1':
            p = doc.add_paragraph(style='Heading 1')
            set_bidi(p)
            pf = p.paragraph_format
            pf.alignment = WD_ALIGN_PARAGRAPH.RIGHT
            pf.page_break_before = True
            pf.space_before = Pt(0)
            pf.space_after = Pt(13)
            pf.keep_with_next = True
            r = p.add_run(block[1])
            style_run(r, size=19.5, bold=True, color=NAVY)
            p_border(p, 'bottom', color=ACCENT, sz=12, space=6)
        elif kind == 'h2':
            p = doc.add_paragraph(style='Heading 2')
            set_bidi(p)
            pf = p.paragraph_format
            pf.alignment = WD_ALIGN_PARAGRAPH.RIGHT
            pf.space_before = Pt(13)
            pf.space_after = Pt(5)
            pf.keep_with_next = True
            r = p.add_run(block[1])
            style_run(r, size=13.5, bold=True, color=ACCENT)
        elif kind == 'lead':
            add_par(doc, block[1], size=11, color='2B3A4A', after=8, line=1.5)
        elif kind == 'p':
            add_par(doc, block[1])
        elif kind == 'ul':
            add_bullets(doc, block[1])
            add_par(doc, '', after=1, size=4, line=1.0)
        elif kind == 'ol':
            add_bullets(doc, block[1], numbered=True)
            add_par(doc, '', after=1, size=4, line=1.0)
        elif kind == 'table':
            _, title, headers, rows, widths = block[:5]
            opts = block[5] if len(block) > 5 else {}
            if isinstance(opts, bool):
                opts = {'small': opts}
            add_table(doc, title, headers, rows, widths,
                      small=opts.get('small', False), keep=opts.get('keep', False))
        elif kind in ('note', 'warn'):
            add_box(doc, kind, block[1], block[2])
        elif kind == 'img':
            add_image(doc, block[1], block[2], block[3])
        elif kind == 'code':
            add_code(doc, block[1])

    doc.save(DOCX_PATH)
    return headings


def to_pdf():
    if os.path.exists(PDF_PATH):
        os.remove(PDF_PATH)
    profile = '/tmp/opencode/lo_profile_guide'
    cmd = [
        'soffice', '--headless', '--norestore',
        '-env:UserInstallation=file://' + profile,
        '--convert-to', 'pdf:writer_pdf_Export', '--outdir', OUT_DIR, DOCX_PATH,
    ]
    res = subprocess.run(cmd, capture_output=True, text=True, timeout=180)
    if not os.path.exists(PDF_PATH):
        print(res.stdout, res.stderr)
        raise SystemExit('LibreOffice conversion failed')


def main():
    headings = build(None)
    to_pdf()
    pages = extract_heading_pages(PDF_PATH, headings)
    for attempt in range(5):
        build(pages)
        to_pdf()
        new_pages = extract_heading_pages(PDF_PATH, headings)
        print('attempt', attempt + 1, 'pages:', [p for p in new_pages])
        if new_pages == pages:
            break
        pages = new_pages
    info = subprocess.run(['pdfinfo', PDF_PATH], capture_output=True, text=True).stdout
    for line in info.splitlines():
        if line.startswith(('Pages', 'Page size', 'Title')):
            print(line)
    print('PDF:', os.path.relpath(PDF_PATH, ROOT))


if __name__ == '__main__':
    main()
