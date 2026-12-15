{{--
    Abertura animada do app das lojas (Capacitor). Só entra quando a página é aberta dentro do app
    (marca BrasaPay-App/<android|ios> no user agent, ver app.blade.php) e só uma vez por abertura do app:
    - primeira vez depois de instalar: versão completa (~4 s): o B em fragmentos girando em círculo e se montando,
      laser, energia nos traços, cor da marca, falha digital, nome e zoom atravessando a tela;
    - nas outras aberturas: versão curta (~2,5 s), a partir do B já montado;
    - "reduzir movimento" ligado no aparelho: só a logo parada, saindo em esmaecido;
    - um toque na tela pula a abertura.
    O painel carrega por baixo enquanto isso. Qualquer erro aqui só tira a abertura da frente.
--}}
<div id="bp-intro" aria-hidden="true">
    <svg id="bp-intro-grid"></svg>
    <div id="bp-intro-logo"><svg id="bp-intro-mark"></svg></div>
    <div id="bp-intro-word">Brasa<span>Pay</span></div>
    <div id="bp-intro-line"></div>
    <div id="bp-intro-tag">GATEWAY DE PAGAMENTOS</div>
</div>
<style>
    #bp-intro { position: fixed; inset: 0; z-index: 2147483000; background: #fff; overflow: hidden; pointer-events: auto; -webkit-user-select: none; user-select: none; }
    #bp-intro-grid { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; }
    #bp-intro-logo { position: absolute; width: 210px; height: 210px; transform-origin: 52.6% 57.9%; will-change: transform; }
    #bp-intro-mark { width: 100%; height: 100%; overflow: visible; display: block; }
    #bp-intro-word { position: absolute; left: 0; right: 0; text-align: center; font: 600 34px/1.2 'Lexend', ui-sans-serif, system-ui, sans-serif; letter-spacing: -.4px; color: #0c2b2b; white-space: nowrap; opacity: 0; }
    #bp-intro-word span { background: linear-gradient(90deg, #2bd18a, #19b8d6); -webkit-background-clip: text; background-clip: text; color: transparent; }
    #bp-intro-line { position: absolute; left: 50%; height: 2px; width: 34px; margin-left: -17px; border-radius: 2px; background: linear-gradient(90deg, #87D10F, #099CB9); transform: scaleX(0); }
    #bp-intro-tag { position: absolute; left: 0; right: 0; text-align: center; font: 400 11px/1.2 'Lexend', ui-sans-serif, system-ui, sans-serif; letter-spacing: 3.5px; color: rgba(12,43,43,.5); opacity: 0; }
    #bp-intro.bp-intro-fade { transition: opacity .3s ease; opacity: 0 !important; }
</style>
<script @if(!empty($cspNonce)) nonce="{{ $cspNonce }}" @endif>
@verbatim
(function () {
    var root = document.getElementById('bp-intro');
    if (!root) return;
    var cap = window.Capacitor && window.Capacitor.Plugins ? window.Capacitor.Plugins : null;
    var finished = false;
    function done() {
        if (finished) return;
        finished = true;
        try { if (cap && cap.SystemBars && cap.SystemBars.setStyle) cap.SystemBars.setStyle({ style: 'DARK' }).catch(function () {}); } catch (e) {}
        if (root.parentNode) root.parentNode.removeChild(root);
    }
    function fadeOut() {
        if (finished) return;
        root.classList.add('bp-intro-fade');
        setTimeout(done, 320);
    }
    try {
        // Uma vez por abertura do app: navegar ou recarregar não repete.
        if (sessionStorage.getItem('bp_intro_shown') === '1') { done(); return; }
        sessionStorage.setItem('bp_intro_shown', '1');
    } catch (e) { done(); return; }
    setTimeout(fadeOut, 7000); // teto: nunca prende a pessoa na abertura
    root.addEventListener('pointerdown', fadeOut);

    try {
        var full = false;
        try { full = localStorage.getItem('bp_intro_full_v1') !== '1'; localStorage.setItem('bp_intro_full_v1', '1'); } catch (e) {}
        var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var START = full ? 0 : 1.5, END = 4.05;

        var BG = '#ffffff', RAIL = '#0d4a47', WIRE = '#12a877';
        var INK = [234.5, 246.5];
        var STOPS = [[0,'#87D10F'],[0.25,'#68C426'],[0.39,'#30B05A'],[0.5,'#12A877'],[0.64,'#069FAD'],[0.75,'#099DB9'],[1,'#099CB9']];
        var PATHS = ['M180 97 H330 A70 70 0 0 1 330 237', 'M330 237 A75 75 0 0 1 326 387 H164',
                     'M268 197 H152 C100 197 66 230 66 262 C66 279 74 292 90 302', 'M162 287 H334'];
        var DOTS = [[180,107],[268,197],[162,288],[164,386]];
        var $ = function (id) { return document.getElementById(id); };
        var L = $('bp-intro-mark');
        L.setAttribute('viewBox', (INK[0] - 256) + ' ' + (INK[1] - 256) + ' 512 512');
        var map = function (a, f) { return a.map(f).join(''); };
        var grad = '<linearGradient id="bpi-gb" gradientUnits="userSpaceOnUse" x1="60" y1="0" x2="420" y2="0">' + map(STOPS, function (s) { return '<stop offset="' + s[0] + '" stop-color="' + s[1] + '"/>'; }) + '</linearGradient>';
        var solid = function (paint) {
            return '<g fill="none" stroke="' + paint + '" stroke-width="30" stroke-linecap="round">' + map(PATHS, function (d) { return '<path d="' + d + '"/>'; }) + '</g>'
                + '<g fill="' + paint + '">' + map(DOTS, function (p) { return '<circle cx="' + p[0] + '" cy="' + p[1] + '" r="25"/>'; }) + '</g>';
        };

        // medir os traços
        L.innerHTML = map(PATHS, function (d, i) { return '<path id="bpi-m' + i + '" d="' + d + '"/>'; });
        var LEN = PATHS.map(function (_, i) { return $('bpi-m' + i).getTotalLength(); });
        var PT = function (i, f) { return $('bpi-m' + i).getPointAtLength(LEN[i] * f); };

        // fragmentos: cada traço vira vários pedaços; cada bolinha é um pedaço
        var rnd = function (n) { var v = Math.sin(n * 12.9898 + 4.1) * 43758.5453; return v - Math.floor(v); };
        var FR = [];
        PATHS.forEach(function (d, i) {
            var n = Math.max(2, Math.round(LEN[i] / 46));
            for (var k = 0; k < n; k++) { var f0 = k / n, f1 = (k + 1) / n, c = PT(i, (f0 + f1) / 2); FR.push({ type: 'p', i: i, f0: f0, f1: f1, c: [c.x, c.y] }); }
        });
        DOTS.forEach(function (p) { FR.push({ type: 'd', c: [p[0], p[1]] }); });
        var K = FR.length;
        FR.forEach(function (f, j) {
            f.a = 0.08 + rnd(j) * 0.3;
            f.e = 0.75 + 0.8 * (j / (K - 1));
            f.R = 250 + rnd(j + 50) * 90;
            f.th0 = (j / K) * Math.PI * 6 + rnd(j + 90);
            f.spin = (rnd(j + 130) > 0.5 ? 1 : -1) * (160 + rnd(j + 170) * 260);
            f.rf = Math.hypot(f.c[0] - INK[0], f.c[1] - INK[1]);
            f.af = Math.atan2(f.c[1] - INK[1], f.c[0] - INK[0]);
        });
        var fragMarkup = function (f, j) {
            if (f.type === 'd') {
                return '<g class="bpi-fr"><circle cx="' + f.c[0] + '" cy="' + f.c[1] + '" r="26.8" fill="' + RAIL + '"/><circle cx="' + f.c[0] + '" cy="' + f.c[1] + '" r="24.6" fill="url(#bpi-hp)"/><circle class="bpi-fl" cx="' + f.c[0] + '" cy="' + f.c[1] + '" r="27" fill="' + WIRE + '" opacity="0"/></g>';
            }
            var da = '0 ' + (f.f0 * 1000).toFixed(2) + ' ' + ((f.f1 - f.f0) * 1000 + 0.8).toFixed(2) + ' 4000', d = PATHS[f.i];
            var p = function (extra) { return '<path d="' + d + '" pathLength="1000" stroke-dasharray="' + da + '" fill="none" ' + extra + '/>'; };
            return '<g class="bpi-fr">' + p('stroke="' + RAIL + '" stroke-width="32.4"') + p('stroke="url(#bpi-hp)" stroke-width="28"') + p('class="bpi-fl" stroke="' + WIRE + '" stroke-width="33" opacity="0"') + '</g>';
        };

        L.innerHTML = '<defs>' + grad
            + '<mask id="bpi-mB" maskUnits="userSpaceOnUse" x="-400" y="-400" width="1400" height="1400">' + solid('#fff') + '</mask>'
            + '<clipPath id="bpi-cw"><polygon id="bpi-wipe"/></clipPath>'
            + '<pattern id="bpi-hp" width="7" height="7" patternUnits="userSpaceOnUse"><rect width="7" height="7" fill="#f3fbf8"/><rect id="bpi-hpR" width="7" height="2.4" fill="#2fc79a" opacity=".55"/></pattern>'
            + '<linearGradient id="bpi-gloss" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#fff" stop-opacity="0"/><stop offset=".5" stop-color="#fff" stop-opacity=".9"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></linearGradient>'
            + '<linearGradient id="bpi-sH" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#12a877" stop-opacity="0"/><stop offset=".5" stop-color="#12a877"/><stop offset="1" stop-color="#12a877" stop-opacity="0"/></linearGradient>'
            + '<linearGradient id="bpi-sV" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#2fc79a" stop-opacity="0"/><stop offset="1" stop-color="#2fc79a" stop-opacity=".18"/></linearGradient>'
            + '<radialGradient id="bpi-flG"><stop offset="0" stop-color="#b7f05a" stop-opacity=".45"/><stop offset=".45" stop-color="#2fc79a" stop-opacity=".16"/><stop offset="1" stop-color="#19b8d6" stop-opacity="0"/></radialGradient>'
            + '</defs>'
            + '<circle id="bpi-flash" cx="' + INK[0] + '" cy="' + INK[1] + '" r="340" fill="url(#bpi-flG)" opacity="0"/>'
            + '<g>' + map(FR, fragMarkup) + '</g>'
            + '<g id="bpi-skel" fill="none" stroke="' + WIRE + '" stroke-width="1.8" stroke-linecap="round" opacity="0">' + map(PATHS, function (d) { return '<path d="' + d + '"/>'; }) + '</g>'
            + '<g fill="none" stroke-linecap="round">' + map(PATHS, function (d, i) {
                return '<path class="bpi-pg" d="' + d + '" stroke="#87D10F" stroke-width="12" opacity="0" pathLength="1000" stroke-dasharray="90 3000"/>'
                    + '<path class="bpi-pl" d="' + d + '" stroke="' + RAIL + '" stroke-width="3.6" opacity="0" pathLength="1000" stroke-dasharray="60 3000"/>';
            }) + '</g>'
            + '<g id="bpi-glA" opacity="0" style="mix-blend-mode:multiply">' + solid('#19c8ff') + '</g>'
            + '<g id="bpi-glB" opacity="0" style="mix-blend-mode:multiply">' + solid('#a6e22e') + '</g>'
            + '<g id="bpi-fill" clip-path="url(#bpi-cw)">' + solid('url(#bpi-gb)') + '</g>'
            + '<g mask="url(#bpi-mB)"><polygon id="bpi-edge" fill="#ffffff" opacity="0"/><rect id="bpi-gloss" x="-300" y="-200" width="160" height="900" fill="url(#bpi-gloss)" transform="rotate(25)" opacity="0"/></g>'
            + '<g id="bpi-scan" opacity="0"><rect id="bpi-scanG" x="0" y="0" width="470" height="70" fill="url(#bpi-sV)"/><line id="bpi-scanL" x1="0" x2="470" y1="70" y2="70" stroke="url(#bpi-sH)" stroke-width="2.4"/></g>';
        var frEls = L.querySelectorAll('.bpi-fr'), frFl = L.querySelectorAll('.bpi-fl');
        var pls = L.querySelectorAll('.bpi-pl'), pgs = L.querySelectorAll('.bpi-pg');

        var G = $('bp-intro-grid'), W = window.innerWidth, H = window.innerHeight;
        (function () {
            var s = '', step = 44, x, y;
            for (x = (W / 2) % step; x < W; x += step) s += '<line x1="' + x + '" y1="0" x2="' + x + '" y2="' + H + '"/>';
            for (y = (H * 0.44) % step; y < H; y += step) s += '<line x1="0" y1="' + y + '" x2="' + W + '" y2="' + y + '"/>';
            G.innerHTML = '<g stroke="#0d4a47" stroke-opacity=".05" stroke-width="1">' + s + '</g>';
        })();

        var clamp = function (v) { return v < 0 ? 0 : v > 1 ? 1 : v; };
        var seg = function (t, a, b) { return clamp((t - a) / (b - a)); };
        var eOut = function (x) { return 1 - Math.pow(1 - x, 3); }, eIn = function (x) { return x * x * x; };
        var eIO = function (x) { return x < 0.5 ? 4 * x * x * x : 1 - Math.pow(-2 * x + 2, 3) / 2; };
        var logo = $('bp-intro-logo'), word = $('bp-intro-word'), line = $('bp-intro-line'), tag = $('bp-intro-tag');
        var built = FR.reduce(function (m, f) { return Math.max(m, f.e); }, 0);
        var setA = function (el, k, v) { el.setAttribute(k, v); };

        var render = function (t) {
            G.style.opacity = seg(t, 0, 0.35) * (1 - seg(t, 2.15, 2.75));
            var rot = t * 2.0;
            for (var j = 0; j < K; j++) {
                var f = FR[j], el = frEls[j];
                var p = eIO(seg(t, f.e - 0.6, f.e)), th = f.th0 + rot, af = f.af;
                while (af < th) af += Math.PI * 2;
                var ang = th + (af - th) * p, rad = f.R + (f.rf - f.R) * p;
                var x = INK[0] + rad * Math.cos(ang), y = INK[1] + rad * Math.sin(ang);
                var sc = 0.62 + 0.38 * p, r = (1 - p) * f.spin;
                setA(el, 'transform', 'translate(' + (x - f.c[0]).toFixed(2) + ' ' + (y - f.c[1]).toFixed(2) + ') rotate(' + r.toFixed(1) + ' ' + f.c[0] + ' ' + f.c[1] + ') translate(' + f.c[0] + ' ' + f.c[1] + ') scale(' + sc.toFixed(3) + ') translate(' + (-f.c[0]) + ' ' + (-f.c[1]) + ')');
                var flick = p < 1 && rnd(Math.floor(t * 24) + j * 7) < 0.18 ? 0.35 : 1;
                el.style.opacity = (seg(t, f.a, f.a + 0.18) * flick * (1 - seg(t, 1.9, 2.08))).toFixed(3);
                setA(frFl[j], 'opacity', (p >= 1 ? 0.75 * (1 - seg(t, f.e, f.e + 0.18)) : 0).toFixed(3));
            }
            setA($('bpi-hpR'), 'y', ((t * 30) % 7).toFixed(2));
            $('bpi-skel').style.opacity = 0.8 * seg(t, built - 0.1, built + 0.05) * (1 - seg(t, 1.85, 2.05));
            for (var i = 0; i < PATHS.length; i++) {
                var live = t > built - 0.05 && t < 2.0, ph = ((t - built) * 1.5 + i * 0.27 + 1) % 1, off = (-(ph * 1150) + 90).toFixed(1);
                var o = live ? seg(t, built - 0.05, built + 0.08) : 0;
                setA(pls[i], 'stroke-dashoffset', off); pls[i].style.opacity = 0.9 * o;
                setA(pgs[i], 'stroke-dashoffset', off); pgs[i].style.opacity = 0.45 * o;
            }
            var scn = seg(t, 0.55, 1.6), sy = 40 + ((scn * 2) % 1) * 400;
            $('bpi-scan').style.opacity = scn > 0 && scn < 1 ? 0.9 : 0;
            setA($('bpi-scanG'), 'y', (sy - 70).toFixed(1)); setA($('bpi-scanL'), 'y1', sy.toFixed(1)); setA($('bpi-scanL'), 'y2', sy.toFixed(1));
            var fk = eIO(seg(t, 1.62, 2.02)), kk = -420 + fk * 820;
            setA($('bpi-wipe'), 'points', '-2000,' + (-2000 - kk) + ' 2000,' + (2000 - kk) + ' 2000,4000 -2000,4000');
            setA($('bpi-edge'), 'points', '-2000,' + (-2000 - kk) + ' 2000,' + (2000 - kk) + ' 2000,' + (2016 - kk) + ' -2000,' + (-1984 - kk));
            setA($('bpi-edge'), 'opacity', fk > 0 && fk < 1 ? 0.95 : 0);
            var gk = seg(t, 2.2, 2.6);
            setA($('bpi-gloss'), 'x', (-300 + gk * 760).toFixed(1)); setA($('bpi-gloss'), 'opacity', gk > 0 && gk < 1 ? 1 : 0);
            var gfr = Math.floor(t * 30), gl = t > 2.03 && t < 2.19;
            setA($('bpi-glA'), 'opacity', gl ? 0.7 : 0); setA($('bpi-glB'), 'opacity', gl ? 0.7 : 0);
            setA($('bpi-glA'), 'transform', 'translate(' + (-6 - rnd(gfr) * 10).toFixed(1) + ' ' + (rnd(gfr + 3) * 4 - 2).toFixed(1) + ')');
            setA($('bpi-glB'), 'transform', 'translate(' + (6 + rnd(gfr + 7) * 10).toFixed(1) + ' ' + (rnd(gfr + 9) * 4 - 2).toFixed(1) + ')');
            setA($('bpi-fill'), 'transform', gl ? 'translate(' + (rnd(gfr + 11) * 8 - 4).toFixed(1) + ' 0)' : 'translate(0 0)');
            setA($('bpi-flash'), 'opacity', (seg(t, 2.03, 2.15) * (1 - seg(t, 2.15, 2.9))).toFixed(3));

            var up = eIO(seg(t, 2.2, 2.75)), size = 210, cy = H * (0.44 - 0.06 * up), s = 1 - 0.24 * up;
            var z = eIn(seg(t, 3.25, 3.75)), zoom = 1 + z * 30;
            logo.style.left = (W / 2 - size / 2) + 'px'; logo.style.top = (cy - size / 2) + 'px';
            logo.style.transform = 'scale(' + (s * zoom).toFixed(4) + ')';
            var wy = cy + size * s / 2 + 22, w1 = eOut(seg(t, 2.4, 2.85)), out = seg(t, 3.2, 3.4);
            word.style.top = wy + 'px'; word.style.opacity = w1 * (1 - out);
            word.style.filter = 'blur(' + ((1 - w1) * 8).toFixed(2) + 'px)'; word.style.transform = 'translateY(' + ((1 - w1) * 10).toFixed(2) + 'px)';
            line.style.top = (wy + 52) + 'px'; line.style.transform = 'scaleX(' + eOut(seg(t, 2.65, 2.95)).toFixed(3) + ')'; line.style.opacity = 1 - out;
            var tg = eOut(seg(t, 2.75, 3.1));
            tag.style.top = (wy + 64) + 'px'; tag.style.opacity = tg * (1 - out); tag.style.transform = 'translateY(' + ((1 - tg) * 6).toFixed(2) + 'px)';
            root.style.opacity = 1 - seg(t, 3.7, 4.0);
        };
        window.__bpIntroSeek = render; // usado nos testes de vídeo

        if (reduce) {
            render(3.1); // logo e nome parados
            setTimeout(fadeOut, 900);
        } else {
            render(START);
            try { if (cap && cap.SystemBars && cap.SystemBars.setStyle) cap.SystemBars.setStyle({ style: 'LIGHT' }).catch(function () {}); } catch (e) {}
            try { if (cap && cap.SplashScreen && cap.SplashScreen.hide) cap.SplashScreen.hide().catch(function () {}); } catch (e) {}
            var t0 = null;
            var loop = function (now) {
                if (finished) return;
                if (t0 === null) t0 = now;
                var t = START + (now - t0) / 1000;
                try { render(t); } catch (e) { done(); return; }
                if (t >= END) { done(); return; }
                requestAnimationFrame(loop);
            };
            requestAnimationFrame(loop);
        }
    } catch (e) {
        done();
    }
})();
@endverbatim
</script>
