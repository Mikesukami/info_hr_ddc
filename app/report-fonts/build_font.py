"""Development only: build a renamed OFL Sarabun derivative with a blank U+200B.

Requires fontTools only when rebuilding, never on the PHP production server.
Usage: python build_font.py Sarabun-Regular.ttf DDCReport-Regular.ttf Regular
"""
import sys
from fontTools.ttLib import TTFont
from fontTools.pens.ttGlyphPen import TTGlyphPen

source, output, style = sys.argv[1:]
font = TTFont(source)
glyph_name = "zerowidthspace"
font.setGlyphOrder(font.getGlyphOrder() + [glyph_name])
font["glyf"][glyph_name] = TTGlyphPen(None).glyph()
font["hmtx"].metrics[glyph_name] = (0, 0)
for table in font["cmap"].tables:
    if table.isUnicode():
        table.cmap[0x200B] = glyph_name
names = {1: "DDC Report", 2: style, 3: "DDCReport-" + style,
         4: "DDC Report " + style, 6: "DDCReport-" + style,
         16: "DDC Report", 17: style}
for record in font["name"].names:
    if record.nameID in names:
        record.string = names[record.nameID].encode(record.getEncoding())
font.save(output)
