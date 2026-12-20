#!/usr/bin/env python3
"""ساخت تصویر جلد و برش تصاویر راهنمای سایت‌بان (بدون مرورگر)."""
import os

import arabic_reshaper
from bidi.algorithm import get_display
from PIL import Image, ImageDraw, ImageFilter, ImageFont

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
FONT_DIR = "/usr/share/fonts/truetype/vazirmatn/"
OUT_DIR = os.path.join(ROOT, "outputs", "assets")
ICON = os.path.join(ROOT, "uploads", "file_0000000077008246920e08b43600394e.png")
LOCK_SHOT = os.path.join(
    ROOT, "uploads", "Screenshot_۲۰۲۶-۱۲-۲۰-۱۲-۱۳-۰۲-۳۷۷_ir.siteban.app.jpg"
)
PLUGIN_SHOT = os.path.join(
    ROOT, "uploads", "Screenshot_۲۰۲۶-۱۲-۱۸-۰۰-۱۳-۵۰-۱۶۴_ir.siteban.app.jpg"
)

os.makedirs(OUT_DIR, exist_ok=True)


def fa(text):
    return get_display(arabic_reshaper.reshape(text))


def font(name, size):
    return ImageFont.truetype(FONT_DIR + name, size)


def rounded_mask(size, radius):
    mask = Image.new("L", size, 0)
    ImageDraw.Draw(mask).rounded_rectangle((0, 0, size[0] - 1, size[1] - 1), radius=radius, fill=255)
    return mask


def vertical_gradient(size, top, bottom):
    w, h = size
    base = Image.new("RGB", (1, h))
    px = base.load()
    for y in range(h):
        t = y / max(1, h - 1)
        px[0, y] = tuple(int(top[i] + (bottom[i] - top[i]) * t) for i in range(3))
    return base.resize((w, h))


def glow(canvas, center, radius, color, alpha):
    layer = Image.new("RGBA", canvas.size, (0, 0, 0, 0))
    d = ImageDraw.Draw(layer)
    cx, cy = center
    d.ellipse((cx - radius, cy - radius, cx + radius, cy + radius), fill=color + (alpha,))
    layer = layer.filter(ImageFilter.GaussianBlur(radius // 2.2))
    canvas.alpha_composite(layer)


def crop_screenshot(src, dest, size=(706, 1426)):
    im = Image.open(src).convert("RGB")
    im = im.crop((0, 60, 706, 1486))
    if size and im.size != size:
        im = im.resize(size, Image.LANCZOS)
    im.save(dest)
    return dest


def build_cover():
    W, H = 1240, 1754
    canvas = vertical_gradient((W, H), (5, 20, 39), (10, 46, 78)).convert("RGBA")

    # هاله‌های نرم پس‌زمینه
    glow(canvas, (620, 120), 470, (20, 184, 166), 70)
    glow(canvas, (130, 1580), 430, (37, 99, 235), 70)
    glow(canvas, (1180, 900), 330, (14, 116, 144), 55)

    # کمان‌های تزئینی کم‌رنگ
    deco = Image.new("RGBA", (W, H), (0, 0, 0, 0))
    dd = ImageDraw.Draw(deco)
    dd.arc((-360, 1180, 520, 2060), start=250, end=360, fill=(45, 212, 191, 46), width=26)
    dd.arc((-320, 1220, 480, 2020), start=255, end=355, fill=(56, 189, 248, 30), width=14)
    dd.arc((760, -380, 1700, 560), start=95, end=205, fill=(45, 212, 191, 36), width=22)
    canvas.alpha_composite(deco)

    d = ImageDraw.Draw(canvas)

    # سرنویس
    d.text((620, 92), fa("راهنمای فارسی نصب و استفاده"), font=font("Vazirmatn-Medium.ttf", 31),
           fill=(153, 246, 228), anchor="ma")

    # آیکون با سایه و گوشه‌های گرد
    icon = Image.open(ICON).convert("RGB").resize((292, 292), Image.LANCZOS)
    mask = rounded_mask(icon.size, 42)
    icon.putalpha(mask)
    shadow = Image.new("RGBA", (W, H), (0, 0, 0, 0))
    sd = ImageDraw.Draw(shadow)
    sd.rounded_rectangle((464, 186, 756, 478), radius=42, fill=(0, 0, 0, 150))
    shadow = shadow.filter(ImageFilter.GaussianBlur(26))
    canvas.alpha_composite(shadow)
    canvas.alpha_composite(icon, (474, 168))

    # عنوان و زیرعنوان (چیدمان بر اساس اندازهٔ واقعی متن)
    title_font = font("Vazirmatn-Black.ttf", 148)
    title = fa("سایت‌بان")
    title_top = 492
    d.text((620, title_top), title, font=title_font, fill=(255, 255, 255), anchor="ma")
    tb = d.textbbox((620, title_top), title, font=title_font, anchor="ma")
    bar_y = tb[3] + 20
    d.rounded_rectangle((565, bar_y, 675, bar_y + 8), radius=4, fill=(45, 212, 191))

    sub_font = font("Vazirmatn-SemiBold.ttf", 50)
    sub = fa("مدیریت وردپرس از گوشی")
    sub_top = bar_y + 30
    d.text((620, sub_top), sub, font=sub_font, fill=(222, 233, 246), anchor="ma")
    sb = d.textbbox((620, sub_top), sub, font=sub_font, anchor="ma")

    small_font = font("Vazirmatn-Regular.ttf", 29)
    small = fa("افزونهٔ وردپرس، اپ اندروید و نسخهٔ وب نصب‌شدنی")
    small_top = sb[3] + 22
    d.text((620, small_top), small, font=small_font, fill=(147, 169, 194), anchor="ma")
    mb = d.textbbox((620, small_top), small, font=small_font, anchor="ma")

    # قاب گوشی با اسکرین‌شات صفحهٔ قفل
    shot_path = os.path.join(OUT_DIR, "_phone-lock.png")
    shot = Image.open(crop_screenshot(LOCK_SHOT, shot_path)).convert("RGBA")
    pw = 296
    ph = round(pw * shot.height / shot.width)
    shot = shot.resize((pw, ph), Image.LANCZOS)
    shot.putalpha(rounded_mask((pw, ph), 30))
    fx, fy = 620 - pw // 2, mb[3] + 36
    phone_shadow = Image.new("RGBA", (W, H), (0, 0, 0, 0))
    psd = ImageDraw.Draw(phone_shadow)
    psd.rounded_rectangle((fx - 10, fy - 8, fx + pw + 10, fy + ph + 16), radius=44, fill=(0, 0, 0, 170))
    phone_shadow = phone_shadow.filter(ImageFilter.GaussianBlur(24))
    canvas.alpha_composite(phone_shadow)
    d.rounded_rectangle((fx - 10, fy - 10, fx + pw + 10, fy + ph + 10), radius=42, fill=(20, 36, 56), outline=(71, 105, 138), width=2)
    canvas.alpha_composite(shot, (fx, fy))
    os.remove(shot_path)

    # نوار پایانی: نسخه و انتشار
    pill_y = fy + ph + 44
    pill_w, pill_h = 520, 62
    d.rounded_rectangle((620 - pill_w // 2, pill_y, 620 + pill_w // 2, pill_y + pill_h), radius=31,
                        fill=(13, 58, 92, 235), outline=(45, 212, 191, 190), width=2)
    d.text((620, pill_y + 31), fa("نسخهٔ ۲.۱۹.۰  •  ویژهٔ انتشار در راست‌چین"),
           font=font("Vazirmatn-Medium.ttf", 27), fill=(214, 240, 240), anchor="mm")

    d.text((620, 1688), fa("آذر ۱۴۰۵"), font=font("Vazirmatn-Regular.ttf", 25), fill=(110, 137, 166), anchor="ma")

    out = os.path.join(OUT_DIR, "saiteban-guide-cover.png")
    canvas.convert("RGB").save(out, optimize=True)
    return out


def build_figures():
    crops = {
        "guide-lock-screen.png": LOCK_SHOT,
        "guide-plugins.png": PLUGIN_SHOT,
    }
    for name, src in crops.items():
        crop_screenshot(src, os.path.join(OUT_DIR, name))


if __name__ == "__main__":
    print("cover:", build_cover())
    build_figures()
    print("assets ready in", OUT_DIR)
