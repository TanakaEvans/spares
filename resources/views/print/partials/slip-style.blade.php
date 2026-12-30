{{-- Every slip on 80 mm paper. A slip printer cannot print the outer 4 mm on each side, so nothing may stand there. --}}
* { margin: 0; padding: 0; box-sizing: border-box; }
@page { margin: 0; }
body { font-family: DejaVu Sans Mono, monospace; font-size: 9.5px; color: #000; }
.slip { padding: 8px 19px 14px; word-wrap: break-word; }
table { width: 100%; border-collapse: collapse; }
td { padding: 1px 0; vertical-align: top; word-wrap: break-word; }
.num { text-align: right; white-space: nowrap; padding-left: 6px; }
.rule { border-bottom: 1px dashed #000; margin: 4px 0; }
.b, .b td { font-weight: bold; }
.center { text-align: center; }
.tot { font-weight: bold; font-size: 12px; }
.title { text-align: center; font-weight: bold; font-size: 12px; }
