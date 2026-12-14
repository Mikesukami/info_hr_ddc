Fonts are distributed under OFL.txt, copyright retained from Google Fonts Sarabun.

Sarabun-Regular.ttf and Sarabun-Bold.ttf are the unmodified originals from:
https://github.com/google/fonts/tree/main/ofl/sarabun

DDCReport-Regular.ttf and DDCReport-Bold.ttf are renamed derivatives made by
build_font.py. The only glyph change is an empty zero-advance U+200B. mPDF's
Thai dictionary inserts this word-break marker, which the original font lacks.
All Thai and Latin letter shapes remain unchanged. Renaming avoids confusion
with the unmodified originals. The derived fonts remain under the same OFL.

PDF embeds subsets of DDC Report; Word requests Sarabun with normal font fallback.
The .py file is only needed to reproduce these font assets during development.
Production needs PHP, the packaged fonts and app/vendor; no Python installation.
