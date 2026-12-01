#!/usr/bin/env python3
"""Builds the made-up email files in tests/fixtures/mail/ from the text fixtures:
.eml files (as Outlook on the web, Outlook for Mac or Gmail save them) and an Outlook .msg
(the OLE compound file Outlook for Windows saves). Never use real member details here.
Run: python3 tests/make_mail_fixtures.py
"""
import os, re, struct, quopri, base64
from email.utils import format_datetime
from datetime import datetime, timezone

HERE = os.path.dirname(os.path.abspath(__file__))
FIX = os.path.join(HERE, 'fixtures')
OUT = os.path.join(FIX, 'mail')
os.makedirs(OUT, exist_ok=True)


def split_fixture(name):
    t = open(os.path.join(FIX, name), encoding='utf-8').read()
    subject = re.search(r'^Subject: (.*)$', t, re.M).group(1)
    body = t.split('\n\n', 1)[1]
    return subject, body


def html_of(body):
    rows = ''.join('<tr><td style="padding:4px">%s</td></tr>' % l.replace('&', '&amp;').replace('<', '&lt;') for l in body.splitlines() if l.strip())
    return '<html><body><table>%s</table></body></html>' % rows


def enc_word(s):
    return '=?utf-8?B?%s?=' % base64.b64encode(s.encode()).decode()


def eml(subject, body, msgid, sender='Boxing Canada <messenger@messaging.squareup.com>'):
    qp = lambda s: quopri.encodestring(s.encode('utf-8')).decode()
    when = format_datetime(datetime(2026, 11, 5, 17, 55, tzinfo=timezone.utc))
    return (f'From: {sender}\r\nTo: Boxing Canada <info@boxingcanada.org>\r\nSubject: {enc_word(subject)}\r\nDate: {when}\r\n'
            f'Message-ID: <{msgid}>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary="sq-b1"\r\n\r\n'
            f'--sq-b1\r\nContent-Type: text/plain; charset="utf-8"\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n{qp(body)}\r\n'
            f'--sq-b1\r\nContent-Type: text/html; charset="utf-8"\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n{qp(html_of(body))}\r\n--sq-b1--\r\n')


def html_only_eml(subject, body, msgid):
    b64 = base64.encodebytes(html_of(body).encode('utf-8')).decode()
    return (f'From: Boxing Canada <messenger@messaging.squareup.com>\r\nSubject: {enc_word(subject)}\r\nMessage-ID: <{msgid}>\r\n'
            f'MIME-Version: 1.0\r\nContent-Type: text/html; charset=utf-8\r\nContent-Transfer-Encoding: base64\r\n\r\n{b64}')


def forwarded_eml(inner, msgid):
    return ('From: Coach <coach@boxingcanada.org>\r\nTo: info@boxingcanada.org\r\nSubject: FW: order\r\n'
            f'Message-ID: <{msgid}>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary="fw-1"\r\n\r\n'
            '--fw-1\r\nContent-Type: text/plain; charset=us-ascii\r\n\r\nSee attached.\r\n'
            '--fw-1\r\nContent-Type: message/rfc822\r\nContent-Disposition: attachment; filename="order.eml"\r\n\r\n'
            f'{inner}\r\n--fw-1--\r\n')


# ---------- a minimal OLE compound file writer (version 3, 512-byte sectors) ----------
FREE, ENDC, FATSECT, NOSTREAM = 0xFFFFFFFF, 0xFFFFFFFE, 0xFFFFFFFD, 0xFFFFFFFF


def cfb(tree):
    """tree: dict name -> bytes (stream) or dict (storage). Returns the file bytes."""
    entries = [{'name': 'Root Entry', 'type': 5, 'kids': [], 'data': None}]

    def add(d, parent):
        for name, v in d.items():
            e = {'name': name, 'type': 1 if isinstance(v, dict) else 2, 'kids': [], 'data': None if isinstance(v, dict) else v}
            entries.append(e)
            parent['kids'].append(len(entries) - 1)
            if isinstance(v, dict):
                add(v, e)
    add(tree, entries[0])
    mini, minifat = bytearray(), []
    for e in entries:
        if e['type'] == 2 and len(e['data']) < 4096:
            n = (len(e['data']) + 63) // 64 or 1
            e['start'] = len(minifat)
            minifat += [len(minifat) + i + 1 for i in range(n - 1)] + [ENDC]
            mini += e['data'] + b'\0' * (n * 64 - len(e['data']))
    secs = lambda n: (n + 511) // 512
    dir_secs, mfat_secs, mini_secs = secs(len(entries) * 128), secs(len(minifat) * 4), secs(len(mini))
    big = [e for e in entries if e['type'] == 2 and len(e['data']) >= 4096]
    big_secs = sum(secs(len(e['data'])) for e in big)
    nfat = 1
    while nfat * 128 < nfat + dir_secs + mfat_secs + mini_secs + big_secs:
        nfat += 1
    fat, cur = [FATSECT] * nfat, nfat

    def run(n):
        nonlocal cur
        s = cur
        fat.extend([cur + i + 1 for i in range(n - 1)] + [ENDC])
        cur += n
        return s
    dir_start = run(dir_secs)
    mfat_start = run(mfat_secs) if mfat_secs else ENDC
    mini_start = run(mini_secs) if mini_secs else ENDC
    for e in big:
        e['start'] = run(secs(len(e['data'])))
    fat += [FREE] * (nfat * 128 - len(fat))
    entries[0]['start'], entries[0]['size'] = mini_start, len(mini)
    for e in entries:
        e.setdefault('left', NOSTREAM); e.setdefault('right', NOSTREAM)
        e['child'] = e['kids'][0] if e['kids'] else NOSTREAM
        for a, b in zip(e['kids'], e['kids'][1:]):
            entries[a]['right'] = b
    d = bytearray()
    for e in entries:
        nm = e['name'].encode('utf-16le')
        size = len(e['data']) if e['type'] == 2 else e.get('size', 0)
        start = e.get('start', ENDC if e['type'] != 1 else 0)
        d += nm + b'\0' * (64 - len(nm)) + struct.pack('<HBBIII', len(nm) + 2, e['type'], 1, e['left'], e['right'], e['child'])
        d += b'\0' * 16 + b'\0' * 4 + b'\0' * 16 + struct.pack('<III', start, size, 0)
    hdr = struct.pack('<8s16sHHHHH6sIIIIIIIII', bytes.fromhex('D0CF11E0A1B11AE1'), b'\0' * 16, 0x3E, 3, 0xFFFE, 9, 6, b'\0' * 6,
                      0, nfat, dir_start, 0, 4096, mfat_start, mfat_secs, ENDC, 0)
    hdr += b''.join(struct.pack('<I', i if i < nfat else FREE) for i in range(109))
    pad = lambda b: bytes(b) + b'\0' * ((-len(b)) % 512)
    body = pad(b''.join(struct.pack('<I', x) for x in fat)) + pad(d) + pad(b''.join(struct.pack('<I', x) for x in minifat)) + pad(mini)
    for e in big:
        body += pad(e['data'])
    return hdr + body


def msg_props(subject, body, sender, html=None):
    u = lambda s: s.encode('utf-16le') + b'\0\0'
    p = {'__substg1.0_0037001F': u(subject), '__substg1.0_1000001F': u(body), '__substg1.0_0C1F001F': u(sender),
         '__properties_version1.0': b'\0' * 32}
    if html:
        p['__substg1.0_10130102'] = html.encode('utf-8')
    return p


if __name__ == '__main__':
    s_fr, b_fr = split_fixture('square-order-fr.txt')
    s_en, b_en = split_fixture('square-order-en.txt')
    s_ci, b_ci = split_fixture('square-order-fr-ci-challenge.txt')
    s_mx, b_mx = split_fixture('square-order-merch.txt')
    files = {
        'order-fr.eml': eml(s_fr, b_fr, 'fr-400000001@squareup.test'),
        'order-en-html-only.eml': html_only_eml(s_en, b_en, 'en-400000004@squareup.test'),
        'order-ci-forwarded.eml': forwarded_eml(eml(s_ci, b_ci, 'ci-400000002@squareup.test'), 'fw-1@boxingcanada.test'),
        'order-merch.eml': eml(s_mx, b_mx, 'merch@squareup.test'),
    }
    for n, t in files.items():
        open(os.path.join(OUT, n), 'w', encoding='utf-8', newline='').write(t)
    open(os.path.join(OUT, 'order-fr-outlook.msg'), 'wb').write(cfb(msg_props(s_fr, b_fr, 'messenger@messaging.squareup.com', html_of(b_fr))))
    # Forwarded from Outlook with the Square email attached as an Outlook item.
    fw = msg_props('FW: order', 'See attached.', 'coach@boxingcanada.org')
    fw['__attach_version1.0_#00000000'] = {'__substg1.0_3701000D': msg_props(s_en, b_en + '\n' + 'x' * 5000, 'messenger@messaging.squareup.com'), '__properties_version1.0': b'\0' * 8}
    open(os.path.join(OUT, 'order-en-forwarded-outlook.msg'), 'wb').write(cfb(fw))
    print('wrote', sorted(os.listdir(OUT)))
