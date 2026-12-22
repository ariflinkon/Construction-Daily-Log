{{-- Black on white, thin lines and one colour of the company. Never letter-spacing: it breaks Bangla. --}}
body { font-family: hindsiliguri; font-size: 9.5pt; line-height: 1.5; color: #111; }
table { border-collapse: collapse; width: 100%; }
td, th { vertical-align: top; text-align: left; font-weight: normal; }
.head td { vertical-align: middle; }
.company { font-size: 14pt; font-weight: bold; }
.contact { font-size: 8pt; color: #444; }
.rule { border-top: 1.4pt solid {{ $color }}; margin: 6pt 0 8pt; }
h1 { font-size: 15pt; margin: 0; font-weight: bold; color: {{ $color }}; line-height: 1.5; }
.other { font-size: 9pt; color: #444; }
h2, .heading { font-size: 10.5pt; margin: 11pt 0 3pt; font-weight: bold; color: {{ $color }}; page-break-after: avoid; }
.facts td { padding: 1.8pt 6pt 1.8pt 0; border-bottom: 0.2pt solid #d5d5d5; }
.facts .label { color: #555; width: 18%; }
.facts .value { width: 32%; }
.rows th { border-bottom: 0.8pt solid #111; padding: 2.4pt 5pt 2.4pt 0; font-weight: bold; font-size: 8.5pt; }
.rows td { border-bottom: 0.2pt solid #bbb; padding: 2.8pt 5pt 2.8pt 0; }
.rows tr { page-break-inside: avoid; }
.rows .n { text-align: right; padding-right: 12pt; }
.sum td { font-weight: bold; border-bottom: none; }
.stop { border: 0.8pt solid #111; padding: 8pt 10pt; margin: 9pt 0; font-size: 12pt; font-weight: bold; text-align: center; }
.stop .why { font-size: 10pt; font-weight: normal; }
p { margin: 0 0 4pt; }
.photos { margin-top: 2pt; page-break-inside: avoid; }
.photos .heading { padding: 11pt 0 5pt; }
.photos td { width: 50%; padding: 0 4pt 7pt 0; }
.caption { font-size: 8.5pt; padding-top: 3pt; }
.time { font-size: 7.5pt; color: #555; }
.sign { margin-top: 20pt; page-break-inside: avoid; }
.sign td { width: 30%; padding: 0; text-align: center; vertical-align: bottom; }
.sign .gap { width: 5%; }
.sign .line { border-top: 0.6pt solid #111; padding-top: 3pt; vertical-align: top; }
.foot { font-size: 7.5pt; color: #555; border-top: 0.2pt solid #999; }
.foot td { padding-top: 3pt; vertical-align: middle; }
