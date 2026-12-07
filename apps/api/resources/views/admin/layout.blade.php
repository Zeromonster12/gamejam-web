<!doctype html>
<html lang="sk">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="dark">
<title>{{ $title ?? 'Admin' }} – {{ config('gamejam.event_name') }}</title>
<link rel="icon" href="/icon.svg" type="image/svg+xml">
<style nonce="{{ $cspNonce }}">
@font-face{font-family:"Silkscreen";font-style:normal;font-weight:400;font-display:swap;src:url("/fonts/silkscreen-sk.woff2") format("woff2")}
:root{--bg:#1c141e;--card:#261b2e;--window:#211933;--shadow:#0c080e;--ink:#f3e4f2;--grey:#9a849c;--dim:#55425a;--pink:#f24ed6;--violet:#9d2ce8;--lime:#a0d14f;--navy:#231c4a;--red:#be1634;--gold:#cc821a;--px:"Silkscreen","Space Mono",ui-monospace,monospace}
*{box-sizing:border-box}
html{background:var(--bg);scroll-padding-top:72px}
body{margin:0;min-height:100vh;background:var(--bg);color:var(--ink);font:14px/1.5 "Space Mono",ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}
a{color:inherit}
p,figure{margin:0}
:focus-visible{outline:3px solid var(--lime);outline-offset:2px}
.px{font-family:var(--px);text-transform:uppercase}
.wrap{max-width:72rem;margin:0 auto;padding:24px 16px 80px;display:flex;flex-direction:column;gap:40px}
.top{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:16px;border-bottom:4px solid var(--violet);padding-bottom:16px}
.kicker{font-family:var(--px);font-size:12px;text-transform:uppercase;letter-spacing:.15em;color:var(--lime)}
h1{margin:0;font-family:var(--px);font-weight:400;text-transform:uppercase;color:var(--pink);font-size:clamp(26px,5vw,36px);line-height:1.1}
h2{margin:0;font-family:var(--px);font-weight:400;text-transform:uppercase;color:var(--lime);font-size:clamp(18px,3vw,24px);line-height:1.2}
h3{margin:0;font-family:var(--px);font-weight:400;text-transform:uppercase;font-size:12px;color:var(--grey)}
.muted{color:var(--grey)}.small{font-size:12px}.prose{max-width:65ch}
.c-lime{color:var(--lime)}.c-pink{color:var(--pink)}.c-gold{color:var(--gold)}.c-ink{color:var(--ink)}.c-dim{color:var(--dim)}
.nav{display:flex;flex-wrap:wrap;gap:8px}
.btn{display:inline-block;border:2px solid var(--violet);background:var(--window);color:var(--ink);padding:6px 12px;font:12px/1.4 var(--px);text-transform:uppercase;letter-spacing:.03em;box-shadow:3px 3px 0 var(--shadow);cursor:pointer;text-decoration:none}
.btn:hover{border-color:var(--pink)}
.btn.primary{background:var(--lime);border-color:var(--lime);color:var(--bg)}
.btn.primary:hover{background:var(--ink);border-color:var(--ink)}
.btn.danger{background:var(--red);border-color:var(--red);color:var(--ink)}
.btn.danger:hover{background:var(--pink);border-color:var(--pink)}
.btn.ghost{background:transparent;border-color:var(--dim);color:var(--grey);box-shadow:none}
.btn.ghost:hover{border-color:var(--red);color:var(--ink)}
.btn[aria-busy=true]{opacity:.6;cursor:wait}
.input{min-width:0;max-width:100%;border:2px solid var(--violet);background:var(--bg);color:var(--ink);padding:6px 8px;font:13px/1.4 "Space Mono",ui-monospace,monospace}
.input:focus{outline:none;border-color:var(--lime)}
textarea.input{resize:vertical;width:100%}
.field{display:flex;flex-direction:column;gap:4px;font-size:12px;color:var(--grey)}
.row{display:flex;flex-wrap:wrap;align-items:flex-end;gap:8px}
.stack{display:flex;flex-direction:column;gap:16px}
.flash{position:sticky;top:0;z-index:10;border:4px solid var(--lime);background:var(--window);padding:10px 14px;box-shadow:4px 4px 0 var(--shadow);font-size:13px}
.flash.err{border-color:var(--pink);color:var(--pink)}
.alert{border:4px solid var(--pink);background:var(--shadow);padding:16px;font-size:13px}
.stats{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:12px;margin:0}
.stat{position:relative;border:4px solid var(--violet);background:var(--window);padding:12px;box-shadow:4px 4px 0 var(--shadow)}
.stat.hot{border-color:var(--pink)}
.stat:has(a):hover,.stat:has(a:focus-visible){border-color:var(--lime)}
.stat dt{font-size:12px;color:var(--grey)}
.stat dt a{text-decoration:none;outline:none}
.stat dt a::after{content:"";position:absolute;inset:0}
.stat dd{margin:0;font:30px/1.2 var(--px)}
.badge{display:inline-block;border:2px solid var(--dim);color:var(--grey);padding:3px 6px;font:10px/1 var(--px);text-transform:uppercase}
.b-lime{border-color:var(--lime);color:var(--lime)}.b-pink{border-color:var(--pink);color:var(--pink)}.b-violet{border-color:var(--violet);color:var(--ink)}.b-gold{border-color:var(--gold);color:var(--gold)}
.cards{display:grid;gap:12px;margin:0;padding:0;list-style:none}
@media (min-width:768px){.cards.two{grid-template-columns:1fr 1fr}.split{grid-template-columns:1fr 1fr}}
@media (min-width:1024px){.cards.lg-two{grid-template-columns:1fr 1fr}.charts{grid-template-columns:1fr 1fr}}
.card{border:2px solid var(--dim);background:var(--card);padding:12px;box-shadow:3px 3px 0 var(--shadow);min-width:0}
.person{min-width:0;flex:1}
.person .name{font-weight:700;margin-right:4px}
.person .head{display:flex;flex-wrap:wrap;align-items:center;gap:6px}
dl.kv{display:grid;grid-template-columns:auto 1fr;gap:4px 12px;font-size:12px;margin:8px 0 0}
dl.kv dt{color:var(--grey)}
dl.kv dd{margin:0;min-width:0;overflow-wrap:anywhere}
.block{display:block}
.actions{margin-top:12px;display:flex;flex-wrap:wrap;align-items:flex-end;gap:8px;border-top:2px solid var(--dim);padding-top:12px}
.push{margin-left:auto}
.pick{display:flex;align-items:flex-start;gap:12px}
.pick input{margin-top:4px;width:20px;height:20px;accent-color:var(--lime);flex:none}
.create{border:2px solid var(--lime);background:var(--window);padding:16px;box-shadow:4px 4px 0 var(--shadow);display:flex;flex-direction:column;gap:12px}
.team{border:4px solid var(--violet);background:var(--window);box-shadow:6px 6px 0 var(--shadow)}
.team>summary{list-style:none;cursor:pointer;display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;background:var(--navy);padding:12px 16px}
.team>summary::-webkit-details-marker{display:none}
.team[open]>summary{border-bottom:4px solid var(--violet)}
.team>summary:hover .tname{color:var(--lime)}
.arrow{font-size:12px;color:var(--lime);display:inline-block;transition:transform .1s}
.team[open] .arrow{transform:rotate(90deg)}
.tname{margin:0;font:18px/1.2 var(--px);text-transform:uppercase;color:var(--ink);min-width:0;overflow-wrap:anywhere}
.badges{margin-left:auto;display:flex;flex-wrap:wrap;gap:8px}
.preview{width:100%;padding-left:24px;font-size:12px;color:var(--grey);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.team[open] .preview{display:none}
.tbody{display:grid;gap:12px;padding:16px}
.split{display:grid;gap:16px;border-top:4px solid var(--dim);padding-top:16px}
fieldset{border:0;margin:0;padding:0;display:flex;flex-direction:column;gap:4px;font-size:12px;color:var(--grey)}
legend{padding:0;margin-bottom:4px}
.radio{display:flex;align-items:center;gap:8px}
.confirm,.armed{display:inline-flex;flex-wrap:wrap;align-items:center;gap:8px}
.tablewrap{overflow-x:auto;border:2px solid var(--dim)}
table{width:100%;border-collapse:collapse;text-align:left;font-size:12px}
thead{background:var(--navy);color:var(--grey);font-family:var(--px);text-transform:uppercase}
th,td{padding:6px 12px;vertical-align:top}
tbody tr,tfoot tr{border-top:1px solid var(--dim)}
tfoot{border-top:4px solid var(--dim);background:var(--window);color:var(--grey)}
tfoot th{font-weight:400}
caption{background:var(--navy);padding:8px 12px;text-align:left;font:12px var(--px);text-transform:uppercase;color:var(--grey)}
.num{text-align:right;font-variant-numeric:tabular-nums}
.ctr{text-align:center;font-variant-numeric:tabular-nums}
.nowrap{white-space:nowrap}
.pre{white-space:pre-line;overflow-wrap:anywhere}
.danger-zone{border:4px solid var(--red);background:var(--shadow);padding:16px;display:flex;flex-direction:column;gap:12px}
.danger-zone h2{color:var(--pink)}
.bars{display:flex;flex-direction:column;gap:8px;margin:0;padding:0;list-style:none}
.bars li{display:grid;grid-template-columns:minmax(0,11rem) 1fr 2.5rem;align-items:center;gap:12px;font-size:12px}
.bar{height:12px;background:var(--window)}
.bar span{display:block;height:100%;background:var(--lime)}
.bars .val{text-align:right;font:14px var(--px)}
.chips{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0 0;padding:0;list-style:none}
.chips li{border:2px solid var(--gold);background:var(--window);padding:4px 8px;font-size:12px}
.charts{display:grid;gap:40px}
.chart{display:flex;gap:8px;height:144px}
.axis{display:flex;flex-direction:column;justify-content:space-between;width:24px;text-align:right;font:10px var(--px);color:var(--grey)}
.cols{display:flex;flex:1;align-items:flex-end;gap:2px;height:100%;margin:0;padding:0;list-style:none;border-left:2px solid var(--dim);border-bottom:2px solid var(--dim)}
.cols li{display:flex;flex:1;align-items:flex-end;height:100%;min-width:0;max-width:48px}
.cols li span{display:block;width:100%;background:var(--lime)}
.cols li:hover span{background:var(--pink)}
.xaxis{display:flex;justify-content:space-between;padding-left:32px;font-size:10px;color:var(--grey)}
.login{max-width:28rem;min-height:100vh;margin:0 auto;padding:40px 16px;display:flex;flex-direction:column;justify-content:center}
.window{border:4px solid var(--violet);background:var(--window);padding:24px;box-shadow:6px 6px 0 var(--shadow)}
.login form{display:flex;flex-direction:column;gap:12px;margin-top:24px}
.login label{font:14px var(--px);text-transform:uppercase;color:var(--grey)}
.login .input{padding:8px 12px;font-size:14px}
.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
[hidden]{display:none!important}
</style>
</head>
<body>
@if (session('flash'))
<div class="flash {{ session('flash')['ok'] ? '' : 'err' }}" role="status" data-testid="flash">{{ session('flash')['message'] }}</div>
@endif
@yield('body')
<script nonce="{{ $cspNonce }}">
document.addEventListener('click', function (e) {
  var arm = e.target.closest('[data-arm]');
  if (arm) {
    var box = arm.closest('.confirm');
    arm.hidden = true;
    box.querySelector('[data-armed]').hidden = false;
    box.querySelector('[data-armed] [type=submit]').focus();
    return;
  }
  var disarm = e.target.closest('[data-disarm]');
  if (disarm) {
    var c = disarm.closest('.confirm');
    c.querySelector('[data-armed]').hidden = true;
    var a = c.querySelector('[data-arm]');
    a.hidden = false;
    a.focus();
    return;
  }
  var toggle = e.target.closest('[data-toggle-all]');
  if (toggle) {
    var open = toggle.getAttribute('data-toggle-all') === 'open';
    document.querySelectorAll('details.team').forEach(function (d) { d.open = open; });
  }
});
document.addEventListener('submit', function (e) {
  var btn = e.submitter;
  if (!btn) return;
  setTimeout(function () { btn.disabled = true; btn.setAttribute('aria-busy', 'true'); }, 0);
});
document.querySelectorAll('[data-w]').forEach(function (el) { el.style.width = el.getAttribute('data-w') + '%'; });
document.querySelectorAll('[data-h]').forEach(function (el) {
  el.style.height = el.getAttribute('data-h') + '%';
  if (el.getAttribute('data-h') !== '0') el.style.minHeight = '2px';
});
window.addEventListener('pageshow', function () {
  document.querySelectorAll('[aria-busy=true]').forEach(function (b) { b.disabled = false; b.removeAttribute('aria-busy'); });
});
(function () {
  var id = location.hash.slice(1);
  var el = id && document.getElementById(id);
  if (el && el.tagName === 'DETAILS') el.open = true;
})();
</script>
</body>
</html>
