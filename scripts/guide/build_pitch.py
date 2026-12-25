"""Builds the Urdu pitch deck in two forms from one slide list:

    docs/pitch/presentation.html  - one self-contained file (fonts and pictures inside), works offline,
                                    arrow keys / space to move, F for full screen, prints one slide per page
    docs/pitch/presentation.pptx  - the same slides for PowerPoint / Google Slides

    python3 scripts/guide/build_pitch.py
"""

from __future__ import annotations

import base64
import html
import io
import sys
from pathlib import Path

from PIL import Image

sys.path.insert(0, str(Path(__file__).resolve().parent))
from urdu_html import ROOT, bidi_isolate, font_css  # noqa: E402

SHOTS = ROOT / "docs/screenshots/guide-ur"
OUT = ROOT / "docs/pitch"

# kind: title | bullets | shot | shots | table | end
# "img": guide screenshot ids; "steps": numbered lines that match the red numbers on the picture
SLIDES: list[dict] = [
    {"kind": "title", "title": "آئی ایم ایس", "sub": "داخلہ، فیس، کلاسیں، سرٹیفکیٹ اور حسابات: ادارے کا مکمل انتظام ایک جگہ", "img": "02-dashboard-owner",
     "meta": "Institute Management System · اردو اور English · کمپیوٹر، ٹیبلٹ اور موبائل"},
    {"kind": "bullets", "title": "آج اداروں کے مسائل", "points": [
        "فیس رجسٹر، رسید بک اور ایکسل الگ الگ: کس کی کتنی فیس باقی ہے، فوراً معلوم نہیں",
        "یاد دہانی ہاتھ سے: بہت سی رقم صرف بھولنے کی وجہ سے مہینوں رکی رہتی ہے",
        "کس ٹیچر، کس لیب اور کس گھنٹے میں جگہ خالی ہے، اندازے پر: نشستیں خالی، آمدن کم",
        "نقدی اور رسیدوں پر نگرانی کمزور، کس نے کیا بدلا اس کا ریکارڈ نہیں",
        "برانچیں بڑھیں تو حساب بکھر جاتا ہے، ہیڈ آفس کو پوری تصویر نہیں ملتی",
        "مارکیٹنگ کی انکوائریاں ضائع، سرٹیفکیٹ کی تصدیق کا کوئی طریقہ نہیں",
    ]},
    {"kind": "table", "title": "آئی ایم ایس ایک نظر میں", "head": ["حصہ", "کیا ملتا ہے"], "rows": [
        ["داخلہ", "5 قدم، کیمرہ تصویر، شناختی کارڈ / موبائل کی درست شکل، دہرا داخلہ ناممکن"],
        ["کلاسیں", "رفتار (1، 2، 4 گھنٹے)، ایک وقت میں ایک کورس، لیب کی نشستوں کی درست گنتی"],
        ["فیس", "خودکار شیڈول، انوائس، لیٹ فیس، رعایت، کوپن، فیس میں ایک ساتھ تبدیلی"],
        ["وصولی", "آج کا ڈیسک، رسید، یاد دہانی واٹس ایپ / ایس ایم ایس / ای میل"],
        ["مارکیٹنگ", "آن لائن داخلہ فارم، ملاقات کی بکنگ، مہم کے لنک، QR پوسٹر"],
        ["تعلیم", "حاضری، نمبر، سرٹیفکیٹ QR تصدیق کے ساتھ، آئی ڈی کارڈ"],
        ["حسابات", "ڈبل انٹری کھاتے، آمدن و خرچ، بیلنس شیٹ، تنخواہ"],
        ["رپورٹس", "گنجائش میٹرکس، کاروباری خلاصہ، اپنی رپورٹ خود بنائیں"],
    ]},
    {"kind": "shot", "title": "ڈیش بورڈ: پورا ادارہ ایک اسکرین پر", "img": "02-dashboard-owner", "steps": [
        "برانچ بدلیں یا «All branches» سے سب کا اکٹھا حساب", "کوئی بھی صفحہ تلاش (Ctrl K)", "اردو / English",
        "نوٹیفکیشن: نیا داخلہ، رقم وصول، آن لائن فارم", "طالب علم، رسید یا سرٹیفکیٹ فوراً تلاش", "صرف اجازت والے حصے نظر آتے ہیں"]},
    {"kind": "shots", "title": "داخلہ: پانچ چھوٹے قدم", "img": ["31-admission-person", "32-admission-contacts"], "points": [
        "شناختی کارڈ خود 00000-0000000-0 کی شکل میں، غلط نمبر قبول نہیں",
        "موبائل 0300-1234567 کی شکل، نیٹ ورک خود پہچانا جاتا ہے",
        "واٹس ایپ / ایس ایم ایس صرف طالب علم کی اجازت سے"]},
    {"kind": "shots", "title": "کیمرہ تصویر اور آئی ڈی کارڈ", "img": ["33-admission-photo", "35-id-cards"], "points": [
        "ویب کیم یا موبائل کیمرے سے براہ راست تصویر، یا فائل اپ لوڈ",
        "بینک کارڈ سائز آئی ڈی کارڈ، A4 شیٹ پر 9 یا 10 اکٹھے، کٹنگ کے نشانوں کے ساتھ"]},
    {"kind": "shot", "title": "اندراج: رفتار، تاریخ اور خالی نشست", "img": "41-enrol-seat", "steps": [
        "ریگولر 1 گھنٹہ، فاسٹ ٹریک 2 گھنٹے، کریش 4 گھنٹے", "شروع کی تاریخ: اتوار اور چھٹیاں خود چھوڑ دی جاتی ہیں",
        "ہر خانے میں پوری مدت کی خالی نشستیں: سبز خالی، سرمئی بھرا", "نشست بعد میں بھی دی جا سکتی ہے", "گنتی: کتنے گھنٹے چنے، کتنے چاہییں"]},
    {"kind": "shot", "title": "ایک وقت میں ایک کورس: شیڈول خود بنتا ہے", "img": "43-enrol-schedule", "steps": [
        "کورس ایک کے بعد ایک: ورڈ، پھر ایکسل، پھر پاورپوائنٹ (ریگولر ~1 ماہ، فاسٹ ~15 دن، کریش ~7 دن فی کورس)",
        "فیس شیڈول: ہر قسط کی تاریخ اور رقم، انوائس مقررہ دن خود جاری"]},
    {"kind": "shots", "title": "فیس وصولی اور رسید", "img": ["50-collect", "45-enrol-done"], "points": [
        "رقم پہلے سب سے پرانی فیس میں، زائد رقم ایڈوانس",
        "تھرمل 80 ملی میٹر یا A4 رسید، واٹس ایپ پر بھی",
        "اندراج، انوائس، رسید اور کھاتہ ایک ہی ٹرانزیکشن میں: یا سب، یا کچھ نہیں"]},
    {"kind": "shot", "title": "آج کا ڈیسک: آج کس سے کتنا لینا ہے", "img": "51-today-desk", "steps": [
        "ٹیچر، کلاس، وقت یا پروگرام کے حساب سے", "صرف لیٹ فیس والے", "فون", "تیار پیغام کے ساتھ واٹس ایپ",
        "یاد دہانی", "وعدے کی تاریخ", "سیدھا وصولی", "آج کی فہرست A4 پر"]},
    {"kind": "shots", "title": "خودکار یاد دہانی", "img": ["73-rules", "58-remind-dialog"], "points": [
        "5 دن پہلے، 3 دن پہلے، اسی دن یا لیٹ ہونے پر: ہر اصول آن یا بند",
        "صرف اجازت والوں کو، دن میں ایک بار، رات کو خاموش",
        "ایک کلک میں 22 طلبہ کو یاد دہانی"]},
    {"kind": "shot", "title": "روزانہ فیس پرنٹ، گھنٹے کے حساب سے", "img": "52-fee-day", "steps": [
        "پچھلا / اگلا دن", "صرف واجب الادا یا ادا شدہ", "گھنٹہ چنیں یا سب", "سب ایک ساتھ پرنٹ", "سب طلبہ کو واٹس ایپ پر"]},
    {"kind": "shot", "title": "ٹائم ٹیبل اور گنجائش: ٹیچر × گھنٹہ", "img": "60-matrix-teachers", "steps": [
        "ٹیچر، ٹیچر کی گنجائش، کلاس / لیب، کورس", "دن بدلیں", "فلٹر", "A4 لینڈ اسکیپ / پورٹریٹ پرنٹ", "ایکسل"]},
    {"kind": "shots", "title": "خالی گنجائش: کہاں نئے داخلے دیں", "img": ["61-matrix-capacity", "62-matrix-rooms"], "points": [
        "ہر ٹیچر اور ہر لیب میں ہر گھنٹے کی خالی جگہ", "خانے پر کلک: اس گھنٹے کے طلبہ کے نام",
        "نئی کلاس یا نیا ٹیچر کب چاہیے، اندازے کے بجائے اعداد سے"]},
    {"kind": "shots", "title": "آن لائن داخلہ اور ملاقات (فیس بک / واٹس ایپ مہم)", "img": ["81-online-links", "83-public-register-filled", "85-public-book"], "points": [
        "ہر مہم کا الگ لنک اور QR پوسٹر، وزٹ اور فارم کی گنتی", "فارم ہمیشہ «Pending» جب تک دفتر منظور نہ کرے",
        "طالب علم موبائل پر ملاقات کا وقت خود چنتا اور بدلتا ہے"]},
    {"kind": "shots", "title": "انکوائری سے داخلے تک", "img": ["88-online-review", "89-crm-leads"], "points": [
        "منظوری پر داخلہ فارم پہلے سے بھرا ہوا", "«Already on file»: دہرا ریکارڈ نہیں بنتا",
        "نئی، رابطہ، ملاقات، داخل: کوئی انکوائری ضائع نہیں"]},
    {"kind": "shots", "title": "سرٹیفکیٹ: 12 ڈیزائن اور QR تصدیق", "img": ["93-cert-design", "96-certificates"], "points": [
        "کورس مکمل ہوتے ہی اہل طلبہ کی فہرست", "اردو، انگریزی یا دونوں زبانیں، 300 DPI",
        "ہر سرٹیفکیٹ کا منفرد سیریل اور QR: کوئی بھی آن لائن تصدیق کر سکتا ہے"]},
    {"kind": "shots", "title": "حسابات: خود بخود ڈبل انٹری", "img": ["a1-accounting", "a3-fin-reports"], "points": [
        "ہر فیس، رسید اور خرچ خود کھاتے میں", "ہر برانچ کی الگ کتاب، ہیڈ آفس کا اکٹھا منظر",
        "ٹرائل بیلنس، آمدن کا گوشوارہ، بیلنس شیٹ، واجبات کی عمر، تنخواہ"]},
    {"kind": "shots", "title": "فیصلے کے لیے رپورٹس", "img": ["64-business", "65-builder"], "points": [
        "آمدن، خرچ، منافع، وصولی کی شرح، پیسہ کہاں سے آیا اور کہاں گیا",
        "رپورٹ بلڈر: کوئی بھی ڈیٹا، شرط، گروپ اور میزان چن کر اپنی رپورٹ"]},
    {"kind": "table", "title": "ادارہ بڑھے تو نظام ساتھ بڑھے", "head": ["ضرورت", "آئی ایم ایس میں"], "rows": [
        ["نئی برانچ", "چند منٹ میں: اپنا کوڈ، اپنے نمبر، اپنی کھاتہ بک"],
        ["الگ حساب", "ہر برانچ کی آمدن، خرچ اور نقدی الگ؛ عملہ صرف اپنی برانچ دیکھتا ہے"],
        ["ہیڈ آفس", "سب برانچوں کا اکٹھا ڈیش بورڈ اور موازنہ"],
        ["منتقلی", "طالب علم دوسری برانچ میں، حساب اور تاریخ سمیت"],
        ["گنجائش", "کس برانچ، وقت اور ٹیچر کے پاس جگہ ہے"],
        ["کئی ادارے", "ایک سرور پر الگ الگ ادارے، ڈیٹا مکمل الگ"],
    ]},
    {"kind": "shot", "title": "سیکیورٹی اور ڈیٹا کی حفاظت", "img": "13-role-matrix", "steps": [
        "کوئی بھی اجازت تلاش کریں", "صرف دی ہوئی اجازتیں دیکھیں", "ایک کلک میں پورا حصہ", "موجودہ عہدے کی نقل بنا کر نیا عہدہ"],
        "points": ["108 الگ اجازتیں، 8 تیار عہدے", "آڈٹ لاگ: کس نے، کب، کیا", "UUID لنک: نمبر بدل کر دوسرے کا ریکارڈ نہیں کھلتا", "ACID ٹرانزیکشن، رسید مٹتی نہیں، ہر رات خودکار بیک اپ"]},
    {"kind": "shots", "title": "اردو، موبائل اور انٹرنیٹ کے بغیر", "img": ["05-dashboard-urdu", "06-phone-dashboard"], "points": [
        "پورا سافٹ ویئر اردو میں (دائیں سے بائیں) یا انگریزی میں",
        "دفتر کے نیٹ ورک پر بغیر انٹرنیٹ؛ کوئی بیرونی سروس ضروری نہیں",
        "انٹرنیٹ صرف پیغامات، آن لائن فارم اور باہر سے رسائی کے لیے"]},
    {"kind": "table", "title": "رجسٹر / ایکسل بمقابلہ آئی ایم ایس", "head": ["", "رجسٹر / ایکسل", "آئی ایم ایس"], "rows": [
        ["طالب علم کا پورا حساب", "منٹوں میں، کئی شیٹیں", "ایک صفحہ، فوراً"],
        ["قسط اور لیٹ فیس", "یادداشت اور فارمولے", "خودکار"],
        ["یاد دہانی", "ہاتھ سے فون", "خودکار اور ایک کلک"],
        ["نشستوں کی گنجائش", "اندازہ", "ہر گھنٹے کی درست گنتی"],
        ["نقدی پر نگرانی", "کمزور", "کیشیئر وار، دن بند، منسوخی کا ریکارڈ"],
        ["کس نے کیا بدلا", "معلوم نہیں", "آڈٹ لاگ"],
        ["بیک اپ", "ہاتھ سے یا نہیں", "ہر رات خودکار"],
    ]},
    {"kind": "table", "title": "نفاذ: چار ہفتے", "head": ["ہفتہ", "کام"], "rows": [
        ["1", "انسٹالیشن، ادارہ، برانچیں، عملہ، کورس، فیسیں؛ پرانے طلبہ اور واجبات ایکسل سے"],
        ["2", "ریسپشن اور اکاؤنٹنٹ کی تربیت؛ ایک برانچ پر حقیقی کام، رجسٹر ساتھ ساتھ"],
        ["3", "یاد دہانی کے اصول، پیغامات، آن لائن فارم اور مہم کے لنک"],
        ["4", "جائزہ، باقی برانچیں، رجسٹر بند؛ تصویروں والی اردو گائیڈ ہر عہدے کے لیے"],
    ]},
    {"kind": "table", "title": "سبسکرپشن (تجویزی قیمتیں، حتمی نہیں)", "head": ["پلان", "کس کے لیے", "ماہانہ فی برانچ"], "rows": [
        ["بنیادی", "ایک برانچ، 300 تک فعال طلبہ", "[تجویز: 4,000 روپے]"],
        ["معیاری", "1,000 تک طلبہ، حسابات، تنخواہ، رپورٹ بلڈر، آن لائن فارم", "[تجویز: 7,500 روپے]"],
        ["ملٹی برانچ", "3+ برانچیں، ہیڈ آفس کا اکٹھا منظر", "[تجویز: 6,000 + ہیڈ آفس 5,000]"],
        ["ایک وقتی سیٹ اپ", "ڈیٹا کی منتقلی اور تربیت", "[تجویز: 25,000 تا 50,000]"],
        ["اضافی", "واٹس ایپ بزنس API، ایس ایم ایس کریڈٹ، اپنا ڈیزائن", "اصل لاگت پر + [ ]"],
    ], "note": "سالانہ ادائیگی پر [تجویز: 2 ماہ مفت]؛ پہلی برانچ پر 30 دن مفت آزمائش۔ تمام رقمیں بات چیت سے طے ہوں گی۔"},
    {"kind": "end", "title": "فائدہ اور اگلا قدم", "points": [
        "مثال (ضمانت نہیں): 300 طلبہ × 3,000 روپے = ماہانہ 9 لاکھ؛ وصولی میں صرف 3 فیصد بہتری = تقریباً 27,000 روپے ماہانہ",
        "ریسپشن کا روزانہ ڈیڑھ گھنٹہ حساب کتاب سے آزاد",
        "1) آپ کے کورسز اور فیسوں کے ساتھ 30 منٹ کا ڈیمو",
        "2) ایک برانچ پر 30 دن آزمائش  3) پہلے مہینے کی رپورٹ کا مشترکہ جائزہ",
    ], "contact": "رابطہ: [نام] · [فون / واٹس ایپ] · [ای میل]"},
]


# ---------------------------------------------------------------- pictures

_cache: dict[tuple[str, int], bytes] = {}


def jpeg(shot: str, width: int = 1400) -> bytes:
    key = (shot, width)
    if key not in _cache:
        im = Image.open(SHOTS / f"{shot}.png").convert("RGB")
        if im.width > width:
            im = im.resize((width, round(im.height * width / im.width)), Image.LANCZOS)
        buf = io.BytesIO()
        im.save(buf, "JPEG", quality=82, optimize=True, progressive=True)
        _cache[key] = buf.getvalue()
    return _cache[key]


def data_uri(shot: str, width: int = 1400) -> str:
    return "data:image/jpeg;base64," + base64.b64encode(jpeg(shot, width)).decode()


# ---------------------------------------------------------------- HTML

CSS = r"""
:root{--brand:#1d4ed8;--accent:#e11d48;--ink:#0f172a;--muted:#475569;--soft:#eef2ff}
*{box-sizing:border-box}
html,body{margin:0;height:100%;background:#0b1020;overflow:hidden}
body{font-family:'Nastaliq','Inter',sans-serif;color:var(--ink)}
bdi{font-family:'Inter',sans-serif;unicode-bidi:isolate}
.deck{position:fixed;inset:0;display:flex;align-items:center;justify-content:center}
.slide{position:absolute;width:1280px;height:720px;background:#fff;border-radius:10px;overflow:hidden;display:none;
  flex-direction:column;padding:34px 48px 40px;transform-origin:center center}
.slide.on{display:flex}
.slide h2{margin:0 0 14px;font-size:38px;line-height:1.9;color:#0b1f4d;border-bottom:4px solid var(--brand);padding-bottom:2px}
.slide .body{flex:1;display:flex;gap:26px;min-height:0}
.slide ul,.slide ol{margin:0;padding-inline-start:1.3em;font-size:25px;line-height:2.05}
.slide li{margin:2px 0}
.slide ol.steps{font-size:21px;line-height:1.95;counter-reset:s;list-style:none;padding:0}
.slide ol.steps li{counter-increment:s;display:flex;gap:10px;align-items:flex-start}
.slide ol.steps li::before{content:counter(s);flex:none;width:30px;height:30px;border-radius:50%;background:var(--accent);color:#fff;
  font:700 16px/30px 'Inter',sans-serif;text-align:center;margin-top:10px}
.pic{flex:1.65;min-width:0;display:flex;align-items:center;justify-content:center}
.pic img{max-width:100%;max-height:560px;border-radius:8px;box-shadow:0 4px 18px rgba(15,23,42,.18);border:1px solid #e2e8f0}
.side{flex:1;min-width:0;display:flex;flex-direction:column;justify-content:center}
.pics{flex:1;display:flex;gap:16px;align-items:center;justify-content:center;min-width:0}
.pics img{min-width:0;max-height:420px;max-width:100%;border-radius:8px;box-shadow:0 4px 18px rgba(15,23,42,.18);border:1px solid #e2e8f0;object-fit:contain}
.stack{flex-direction:column;gap:12px}
.stack ul{font-size:21px;line-height:1.9}
table{width:100%;border-collapse:collapse;font-size:22px;line-height:1.85}
th,td{border:1px solid #e2e8f0;padding:4px 14px;text-align:start;vertical-align:top}
th{background:var(--soft);color:#0b1f4d}
td:first-child{font-weight:700;color:#0b1f4d;white-space:nowrap}
.note{margin-top:12px;font-size:19px;color:var(--muted)}
.title{background:linear-gradient(135deg,#1d4ed8 0%,#4f46e5 55%,#7c3aed 100%);color:#fff;padding:0}
.title .wrap{display:flex;height:100%}
.title .txt{flex:1;padding:70px 56px;display:flex;flex-direction:column;justify-content:center;gap:10px}
.title h1{margin:0;font-size:84px;line-height:1.7}
.title p{margin:0;font-size:30px;line-height:2}
.title .meta{font-size:19px;opacity:.85;margin-top:24px}
.title .img{flex:1.15;display:flex;align-items:center;padding:40px 0 40px 40px}
.title .img img{width:100%;border-radius:10px;box-shadow:0 20px 50px rgba(0,0,0,.35);transform:perspective(1200px) rotateY(10deg)}
.end .contact{margin-top:auto;font-size:24px;color:var(--brand)}
.foot{position:absolute;bottom:10px;left:24px;font:13px 'Inter',sans-serif;color:#94a3b8;direction:ltr}
.hint{position:fixed;bottom:8px;right:12px;font:12px 'Inter',sans-serif;color:#64748b;direction:ltr}
@media print{
  @page{size:1280px 720px;margin:0}
  html,body{overflow:visible;background:#fff;height:auto}
  .deck{position:static;display:block}
  .slide{position:relative;display:flex!important;transform:none!important;border-radius:0;break-after:page;page-break-after:always}
  .hint{display:none}
}
"""

JS = r"""
(() => {
  const slides = [...document.querySelectorAll('.slide')];
  let i = Math.max(0, Math.min(slides.length - 1, (parseInt(location.hash.slice(1), 10) || 1) - 1));
  const fit = () => { const s = Math.min(innerWidth / 1300, innerHeight / 740); slides.forEach((el) => (el.style.transform = `scale(${s})`)); };
  const show = (n) => { i = Math.max(0, Math.min(slides.length - 1, n)); slides.forEach((el, k) => el.classList.toggle('on', k === i)); history.replaceState(null, '', '#' + (i + 1)); };
  addEventListener('keydown', (e) => {
    if (['ArrowLeft', 'PageDown', ' ', 'Enter', 'ArrowDown'].includes(e.key)) { e.preventDefault(); show(i + 1); }   // right-to-left: the next slide is on the left
    else if (['ArrowRight', 'PageUp', 'Backspace', 'ArrowUp'].includes(e.key)) { e.preventDefault(); show(i - 1); }
    else if (e.key === 'Home') show(0);
    else if (e.key === 'End') show(slides.length - 1);
    else if (e.key === 'f' || e.key === 'F') (document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen()).catch(() => {});
  });
  addEventListener('click', (e) => show(e.clientX < innerWidth / 2 ? i + 1 : i - 1));
  addEventListener('resize', fit);
  fit(); show(i);
})();
"""


def esc(s: str) -> str:
    return html.escape(s, quote=False)


def ul(points: list[str], cls: str = "") -> str:
    return f'<ul class="{cls}">' + "".join(f"<li>{esc(p)}</li>" for p in points) + "</ul>"


def steps(items: list[str]) -> str:
    return '<ol class="steps">' + "".join(f"<li><span>{esc(p)}</span></li>" for p in items) + "</ol>"


def img(shot: str, width: int = 1400) -> str:
    return f'<img src="{data_uri(shot, width)}" alt="">'


def slide_html(n: int, total: int, s: dict) -> str:
    k = s["kind"]
    foot = f'<div class="foot">IMS · {n} / {total}</div>'
    if k == "title":
        return (f'<section class="slide title"><div class="wrap"><div class="txt"><h1>{esc(s["title"])}</h1><p>{esc(s["sub"])}</p>'
                f'<p class="meta">{esc(s["meta"])}</p></div><div class="img">{img(s["img"])}</div></div>{foot}</section>')
    head = f"<h2>{esc(s['title'])}</h2>"
    if k == "bullets":
        body = f'<div class="body"><div class="side">{ul(s["points"])}</div></div>'
    elif k == "shot":
        side = steps(s["steps"]) + (ul(s["points"]) if s.get("points") else "")
        body = f'<div class="body"><div class="pic">{img(s["img"])}</div><div class="side">{side}</div></div>'
    elif k == "shots":
        pics = "".join(img(x, 1100) for x in s["img"])
        body = f'<div class="body stack"><div class="pics">{pics}</div>{ul(s["points"])}</div>'
    elif k == "table":
        th = "".join(f"<th>{esc(h)}</th>" for h in s["head"])
        trs = "".join("<tr>" + "".join(f"<td>{esc(c)}</td>" for c in r) + "</tr>" for r in s["rows"])
        note = f'<div class="note">{esc(s["note"])}</div>' if s.get("note") else ""
        body = f'<div class="body" style="flex-direction:column"><table><thead><tr>{th}</tr></thead><tbody>{trs}</tbody></table>{note}</div>'
    else:  # end
        body = f'<div class="body" style="flex-direction:column">{ul(s["points"])}<div class="contact">{esc(s["contact"])}</div></div>'
    return f'<section class="slide {k}">{head}{body}{foot}</section>'


def build_html() -> Path:
    total = len(SLIDES)
    slides = "\n".join(slide_html(i + 1, total, s) for i, s in enumerate(SLIDES))
    doc = f"""<!DOCTYPE html>
<html lang="ur" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>آئی ایم ایس — پریزنٹیشن</title>
<style>{font_css()}{CSS}</style>
</head>
<body>
<div class="deck">
{slides}
</div>
<div class="hint">← next · → back · F full screen · Ctrl+P = PDF</div>
<script>{JS}</script>
</body>
</html>
"""
    out = OUT / "presentation.html"
    out.write_text(bidi_isolate(doc), encoding="utf-8")
    return out


# ---------------------------------------------------------------- PowerPoint

def build_pptx() -> Path:
    from pptx import Presentation
    from pptx.dml.color import RGBColor
    from pptx.enum.text import PP_ALIGN
    from pptx.oxml.ns import qn
    from pptx.util import Emu, Inches, Pt

    BRAND, INK, ACCENT, MUTED = RGBColor(0x1D, 0x4E, 0xD8), RGBColor(0x0B, 0x1F, 0x4D), RGBColor(0xE1, 0x1D, 0x48), RGBColor(0x47, 0x55, 0x69)
    URDU_FONT = "Noto Nastaliq Urdu"

    prs = Presentation()
    prs.slide_width, prs.slide_height = Inches(13.333), Inches(7.5)
    blank = prs.slide_layouts[6]
    W, H = prs.slide_width, prs.slide_height

    def para_rtl(p, size: int, color=INK, bold=False, align=PP_ALIGN.RIGHT):
        p.alignment = align
        p.space_after = Pt(4)
        p._p.get_or_add_pPr().set("rtl", "1")
        for r in p.runs:
            r.font.size, r.font.bold = Pt(size), bold
            r.font.color.rgb = color
            rpr = r._r.get_or_add_rPr()
            for tag in ("a:latin", "a:cs"):
                el = rpr.find(qn(tag))
                if el is None:
                    el = rpr.makeelement(qn(tag), {})
                    rpr.append(el)
                el.set("typeface", "Calibri" if tag == "a:latin" else URDU_FONT)
            rpr.set("lang", "ur-PK")

    def textbox(slide, x, y, w, h, lines: list[str], size: int, color=INK, bold=False, bullet=False, numbered=False, align=PP_ALIGN.RIGHT):
        tb = slide.shapes.add_textbox(x, y, w, h)
        tf = tb.text_frame
        tf.word_wrap = True
        for k, line in enumerate(lines):
            p = tf.paragraphs[0] if k == 0 else tf.add_paragraph()
            prefix = f"{k + 1}. " if numbered else ("• " if bullet else "")
            p.text = prefix + line
            para_rtl(p, size, color, bold, align)
        return tb

    def title(slide, text: str):
        textbox(slide, Inches(0.5), Inches(0.25), W - Inches(1), Inches(0.9), [text], 30, INK, True)
        bar = slide.shapes.add_shape(1, Inches(0.5), Inches(1.12), W - Inches(1), Emu(38100))
        bar.fill.solid()
        bar.fill.fore_color.rgb = BRAND
        bar.line.fill.background()

    def picture(slide, shot: str, x, y, max_w, max_h):
        data = jpeg(shot, 1600)
        with Image.open(io.BytesIO(data)) as im:
            ratio = im.width / im.height
        w = min(max_w, int(max_h * ratio))
        h = int(w / ratio)
        slide.shapes.add_picture(io.BytesIO(data), x + (max_w - w) // 2, y + (max_h - h) // 2, w, h)

    def table(slide, head: list[str], rows: list[list[str]], top=Inches(1.4)):
        n_rows, n_cols = len(rows) + 1, len(head)
        shape = slide.shapes.add_table(n_rows, n_cols, Inches(0.5), top, W - Inches(1), Inches(0.5) * n_rows)
        tbl = shape.table
        tbl._tbl.get_or_add_tblPr().set("rtl", "1")
        for r, row in enumerate([head] + rows):
            for c, val in enumerate(row):
                cell = tbl.cell(r, c)
                cell.text = val
                for p in cell.text_frame.paragraphs:
                    para_rtl(p, 16, INK, r == 0 or c == 0)

    for n, s in enumerate(SLIDES, 1):
        sl = prs.slides.add_slide(blank)
        k = s["kind"]
        if k == "title":
            bg = sl.background.fill
            bg.solid()
            bg.fore_color.rgb = BRAND
            textbox(sl, Inches(6.9), Inches(1.6), Inches(6), Inches(1.6), [s["title"]], 60, RGBColor(255, 255, 255), True)
            textbox(sl, Inches(6.9), Inches(3.2), Inches(6), Inches(1.6), [s["sub"]], 22, RGBColor(255, 255, 255))
            textbox(sl, Inches(6.9), Inches(5.2), Inches(6), Inches(0.8), [s["meta"]], 14, RGBColor(0xDB, 0xEA, 0xFE))
            picture(sl, s["img"], Inches(0.5), Inches(1.2), Inches(6.1), Inches(5.1))
            continue
        title(sl, s["title"])
        top = Inches(1.35)
        if k == "bullets":
            textbox(sl, Inches(0.8), top, W - Inches(1.6), H - top - Inches(0.5), s["points"], 22, INK, bullet=True)
        elif k == "shot":
            picture(sl, s["img"], Inches(0.4), top, Inches(8.3), H - top - Inches(0.4))
            lines = s["steps"]
            textbox(sl, Inches(8.9), top, Inches(4.0), Inches(3.8), lines, 15, INK, numbered=True)
            if s.get("points"):
                textbox(sl, Inches(8.9), Inches(5.0), Inches(4.0), Inches(2.0), s["points"], 13, MUTED, bullet=True)
        elif k == "shots":
            count = len(s["img"])
            gap = Inches(0.2)
            each = (W - Inches(1) - gap * (count - 1)) // count
            for j, shot in enumerate(reversed(s["img"])):  # right-to-left: the first picture sits on the right
                picture(sl, shot, Inches(0.5) + j * (each + gap), top, each, Inches(4.4))
            textbox(sl, Inches(0.8), Inches(5.85), W - Inches(1.6), Inches(1.5), s["points"], 15, INK, bullet=True)
        elif k == "table":
            table(sl, s["head"], s["rows"])
            if s.get("note"):
                textbox(sl, Inches(0.8), H - Inches(1.0), W - Inches(1.6), Inches(0.7), [s["note"]], 13, MUTED)
        else:
            textbox(sl, Inches(0.8), top, W - Inches(1.6), Inches(4.5), s["points"], 20, INK, bullet=True)
            textbox(sl, Inches(0.8), H - Inches(1.3), W - Inches(1.6), Inches(0.8), [s["contact"]], 20, BRAND, True)
        textbox(sl, Inches(0.3), H - Inches(0.45), Inches(2), Inches(0.35), [f"IMS · {n} / {len(SLIDES)}"], 10, MUTED, align=PP_ALIGN.LEFT)

    out = OUT / "presentation.pptx"
    prs.save(out)
    return out


if __name__ == "__main__":
    for path in (build_html(), build_pptx()):
        print(f"wrote {path.relative_to(ROOT)} ({path.stat().st_size // 1024} KB)")
    print(f"{len(SLIDES)} slides")
