/*
 * WebGL viewer for the files written by `php aowow --build=modelviewer`.
 * Loaded only when the config MODELVIEWER_3D is enabled; replaces ModelViewer.show() for NPCs and objects.
 * Models are drawn in their bind pose (no animations).
 */

(function ()
{
    if (typeof ModelViewer == 'undefined' || typeof Lightbox == 'undefined')
        return;

    var BLEND_OPAQUE   = 0,
        BLEND_ALPHAKEY = 1,
        BLEND_ALPHA    = 2,
        BLEND_NOALPHA  = 3,
        BLEND_ADD      = 4,
        BLEND_MOD      = 5,
        BLEND_MOD2X    = 6,

        MAT_UNLIT      = 0x01,

        TEX_HARDCODED  = 0,

        WIDTH          = 600,
        HEIGHT         = 400,
        FOV            = Math.PI / 4;

    var VS = [
        'attribute vec3 aPos;',
        'attribute vec3 aNrm;',
        'attribute vec2 aUv;',
        'uniform mat4 uMvp;',
        'varying vec3 vNrm;',
        'varying vec2 vUv;',
        'void main() {',
        '    vNrm = aNrm;',
        '    vUv = aUv;',
        '    gl_Position = uMvp * vec4(aPos, 1.0);',
        '}'
    ].join('\n');

    var FS = [
        'precision mediump float;',
        'uniform sampler2D uTex;',
        'uniform vec3 uLight;',
        'uniform float uAlphaRef;',
        'uniform float uUnlit;',
        'varying vec3 vNrm;',
        'varying vec2 vUv;',
        'void main() {',
        '    vec4 c = texture2D(uTex, vUv);',
        '    if (c.a < uAlphaRef) discard;',
        '    float d = max(dot(normalize(vNrm), uLight), 0.0);',
        '    float l = mix(0.45 + 0.75 * d, 1.0, uUnlit);',
        '    gl_FragColor = vec4(c.rgb * l, c.a);',
        '}'
    ].join('\n');

    var gl, prog, loc = {}, canvas, msgDiv,
        model = null,                                       // { buffers, batches, center, radius }
        cam   = { yaw: 0, pitch: 0.15, dist: 10 },
        drag  = null,
        frame = 0,
        loadId = 0,
        fallbackTex;

    function baseUrl()
    {
        return (window.g_modelViewer3d && g_modelViewer3d.url) || (g_staticUrl + '/modelviewer');
    }

    function getJSON(url)
    {
        return fetch(url).then(function (r)
        {
            if (!r.ok)
                throw new Error(url + ': ' + r.status);

            return r.json();
        });
    }

    /* matrices (column major) */

    function perspective(fov, aspect, near, far)
    {
        var f = 1 / Math.tan(fov / 2), nf = 1 / (near - far);
        return [f / aspect, 0, 0, 0,  0, f, 0, 0,  0, 0, (far + near) * nf, -1,  0, 0, 2 * far * near * nf, 0];
    }

    function lookAt(eye, at, up)
    {
        var z = norm(sub(eye, at)), x = norm(cross(up, z)), y = cross(z, x);
        return [x[0], y[0], z[0], 0,  x[1], y[1], z[1], 0,  x[2], y[2], z[2], 0,  -dot(x, eye), -dot(y, eye), -dot(z, eye), 1];
    }

    function mul(a, b)
    {
        var r = [];
        for (var c = 0; c < 4; c++)
            for (var rw = 0; rw < 4; rw++)
                r[c * 4 + rw] = a[rw] * b[c * 4] + a[4 + rw] * b[c * 4 + 1] + a[8 + rw] * b[c * 4 + 2] + a[12 + rw] * b[c * 4 + 3];
        return r;
    }

    function sub(a, b)   { return [a[0] - b[0], a[1] - b[1], a[2] - b[2]]; }
    function dot(a, b)   { return a[0] * b[0] + a[1] * b[1] + a[2] * b[2]; }
    function cross(a, b) { return [a[1] * b[2] - a[2] * b[1], a[2] * b[0] - a[0] * b[2], a[0] * b[1] - a[1] * b[0]]; }
    function norm(a)     { var l = Math.sqrt(dot(a, a)) || 1; return [a[0] / l, a[1] / l, a[2] / l]; }

    /* GL setup */

    function initGL()
    {
        gl = canvas.getContext('webgl', { alpha: false, antialias: true }) || canvas.getContext('experimental-webgl');
        if (!gl)
            return false;

        var compile = function (type, src)
        {
            var s = gl.createShader(type);
            gl.shaderSource(s, src);
            gl.compileShader(s);
            return s;
        };

        prog = gl.createProgram();
        gl.attachShader(prog, compile(gl.VERTEX_SHADER, VS));
        gl.attachShader(prog, compile(gl.FRAGMENT_SHADER, FS));
        gl.linkProgram(prog);
        if (!gl.getProgramParameter(prog, gl.LINK_STATUS))
            return false;

        ['aPos', 'aNrm', 'aUv'].forEach(function (n) { loc[n] = gl.getAttribLocation(prog, n); });
        ['uMvp', 'uTex', 'uLight', 'uAlphaRef', 'uUnlit'].forEach(function (n) { loc[n] = gl.getUniformLocation(prog, n); });

        fallbackTex = gl.createTexture();
        gl.bindTexture(gl.TEXTURE_2D, fallbackTex);
        gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, 1, 1, 0, gl.RGBA, gl.UNSIGNED_BYTE, new Uint8Array([150, 150, 150, 255]));

        return true;
    }

    function loadTexture(url)
    {
        var tex = gl.createTexture();
        gl.bindTexture(gl.TEXTURE_2D, tex);
        gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, 1, 1, 0, gl.RGBA, gl.UNSIGNED_BYTE, new Uint8Array([150, 150, 150, 255]));

        var img = new Image();
        img.onload = function ()
        {
            var pot = !(img.width & (img.width - 1)) && !(img.height & (img.height - 1));
            gl.bindTexture(gl.TEXTURE_2D, tex);
            gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, img);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, pot ? gl.REPEAT : gl.CLAMP_TO_EDGE);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, pot ? gl.REPEAT : gl.CLAMP_TO_EDGE);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, pot ? gl.LINEAR_MIPMAP_LINEAR : gl.LINEAR);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
            if (pot)
                gl.generateMipmap(gl.TEXTURE_2D);
            redraw();
        };
        img.crossOrigin = 'anonymous';                    // WebGL rejects cross-origin images without CORS (MODELVIEWER_URL on another host)
        img.src = url;

        return tex;
    }

    function freeModel()
    {
        if (!model)
            return;

        model.buffers.forEach(function (b) { gl.deleteBuffer(b); });
        model.textures.forEach(function (t) { gl.deleteTexture(t); });
        model = null;
    }

    // character models: explicit geosets for hair/facial groups (0..3), first variant of every other group
    function geosetVisible(id, geosets)
    {
        if (!geosets)
            return true;

        if (id < 400)
            return geosets.indexOf(id) != -1;

        return id % 100 == 1;
    }

    function buildModel(disp, mesh)
    {
        freeModel();

        var mkBuf = function (target, data)
        {
            var b = gl.createBuffer();
            gl.bindBuffer(target, b);
            gl.bufferData(target, data, gl.STATIC_DRAW);
            return b;
        };

        var m = {
            buffers: [
                mkBuf(gl.ARRAY_BUFFER, new Float32Array(mesh.v)),
                mkBuf(gl.ARRAY_BUFFER, new Float32Array(mesh.n)),
                mkBuf(gl.ARRAY_BUFFER, new Float32Array(mesh.uv)),
                mkBuf(gl.ELEMENT_ARRAY_BUFFER, new Uint16Array(mesh.i))
            ],
            textures: [],
            batches:  []
        };

        var texByKey = {};
        var texture = function (key)
        {
            if (!key)
                return fallbackTex;

            if (!texByKey[key])
            {
                texByKey[key] = loadTexture(baseUrl() + '/textures2/' + key + '.png');
                m.textures.push(texByKey[key]);
            }

            return texByKey[key];
        };

        mesh.b.forEach(function (b)
        {
            if (!geosetVisible(b.g, disp.geosets))
                return;

            var t = mesh.tex[b.t], key = null;
            if (t)
                key = t.type == TEX_HARDCODED ? t.file : (disp.tex[t.type] || null);

            m.batches.push({ start: b.s, count: b.c, blend: b.b, flags: b.f, order: (b.b > BLEND_ALPHAKEY ? 1000 : 0) + b.p * 10 + b.l, tex: texture(key) });
        });

        m.batches.sort(function (a, b) { return a.order - b.order; });

        var min = mesh.box[0], max = mesh.box[1];
        m.center = [(min[0] + max[0]) / 2, (min[1] + max[1]) / 2, (min[2] + max[2]) / 2];
        m.radius = Math.max(0.1, Math.sqrt(dot(sub(max, min), sub(max, min))) / 2);

        model     = m;
        cam.yaw   = 0;
        cam.pitch = 0.15;
        cam.dist  = m.radius / Math.sin(FOV / 2) * 1.05;

        redraw();
    }

    function setBlend(mode)
    {
        gl.depthMask(mode <= BLEND_ALPHAKEY);
        if (mode <= BLEND_ALPHAKEY)
        {
            gl.disable(gl.BLEND);
            return;
        }

        gl.enable(gl.BLEND);
        switch (mode)
        {
            case BLEND_ALPHA:   gl.blendFunc(gl.SRC_ALPHA, gl.ONE_MINUS_SRC_ALPHA); break;
            case BLEND_NOALPHA: gl.blendFunc(gl.ONE, gl.ONE);                       break;
            case BLEND_ADD:     gl.blendFunc(gl.SRC_ALPHA, gl.ONE);                 break;
            case BLEND_MOD:     gl.blendFunc(gl.DST_COLOR, gl.ZERO);                break;
            case BLEND_MOD2X:   gl.blendFunc(gl.DST_COLOR, gl.SRC_COLOR);           break;
            default:            gl.blendFunc(gl.SRC_ALPHA, gl.ONE_MINUS_SRC_ALPHA);
        }
    }

    function draw()
    {
        frame = 0;

        gl.viewport(0, 0, canvas.width, canvas.height);
        gl.clearColor(0.08, 0.08, 0.08, 1);
        gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);

        if (!model)
            return;

        var c   = model.center,
            cp  = Math.cos(cam.pitch),
            dir = [cp * Math.cos(cam.yaw), cp * Math.sin(cam.yaw), Math.sin(cam.pitch)],
            eye = [c[0] + dir[0] * cam.dist, c[1] + dir[1] * cam.dist, c[2] + dir[2] * cam.dist],
            mvp = mul(perspective(FOV, canvas.width / canvas.height, cam.dist / 100, cam.dist + model.radius * 4), lookAt(eye, c, [0, 0, 1]));

        gl.useProgram(prog);
        gl.enable(gl.DEPTH_TEST);
        gl.disable(gl.CULL_FACE);
        gl.uniformMatrix4fv(loc.uMvp, false, new Float32Array(mvp));
        gl.uniform3fv(loc.uLight, norm([dir[0] + 0.3, dir[1] - 0.5, dir[2] + 0.8]));
        gl.uniform1i(loc.uTex, 0);

        [['aPos', 3], ['aNrm', 3], ['aUv', 2]].forEach(function (a, i)
        {
            gl.bindBuffer(gl.ARRAY_BUFFER, model.buffers[i]);
            gl.enableVertexAttribArray(loc[a[0]]);
            gl.vertexAttribPointer(loc[a[0]], a[1], gl.FLOAT, false, 0, 0);
        });
        gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, model.buffers[3]);
        gl.activeTexture(gl.TEXTURE0);

        model.batches.forEach(function (b)
        {
            setBlend(b.blend);
            gl.uniform1f(loc.uAlphaRef, b.blend == BLEND_ALPHAKEY ? 0.878 : (b.blend == BLEND_OPAQUE ? -1 : 0.004));
            gl.uniform1f(loc.uUnlit, b.flags & MAT_UNLIT ? 1 : 0);
            gl.bindTexture(gl.TEXTURE_2D, b.tex);
            gl.drawElements(gl.TRIANGLES, b.count, gl.UNSIGNED_SHORT, b.start * 2);
        });

        gl.depthMask(true);
    }

    function redraw()
    {
        if (!frame)
            frame = requestAnimationFrame(draw);
    }

    /* input */

    function pointer(e)
    {
        var t = e.touches ? e.touches[0] : e;
        return [t.clientX, t.clientY];
    }

    function onDown(e)
    {
        drag = pointer(e);
        e.preventDefault();
    }

    function onMove(e)
    {
        if (!drag)
            return;

        var p = pointer(e);
        cam.yaw  -= (p[0] - drag[0]) * 0.01;
        cam.pitch = Math.max(-1.5, Math.min(1.5, cam.pitch + (p[1] - drag[1]) * 0.01));
        drag = p;
        redraw();
        e.preventDefault();
    }

    function onUp()
    {
        drag = null;
    }

    function onWheel(e)
    {
        if (!model)
            return;

        cam.dist = Math.max(model.radius * 0.3, Math.min(model.radius * 20, cam.dist * (e.deltaY > 0 ? 1.1 : 1 / 1.1)));
        redraw();
        e.preventDefault();
    }

    /* lightbox */

    function message(text)
    {
        msgDiv.text(text || '').toggle(!!text);
    }

    function onShow(dest, first, opt)
    {
        Lightbox.setSize(620, 452);

        if (first)
        {
            dest = $(dest);
            dest.addClass('modelviewer');

            var screen = $('<div/>', { 'class': 'modelviewer-screen', css: { position: 'relative' } });
            canvas = $('<canvas/>', { attr: { width: WIDTH, height: HEIGHT }, css: { display: 'block', cursor: 'move', 'touch-action': 'none' } })[0];
            msgDiv = $('<div/>', { css: { position: 'absolute', left: 0, right: 0, top: '45%', color: '#ccc', 'font-size': '13px' } });
            screen.append(canvas, msgDiv);
            dest.append($('<div/>', { css: { 'background-color': '#181818' } }).append(screen));

            var close = $('<a/>', { 'class': 'modelviewer-close', href: 'javascript:;', click: Lightbox.hide }).append($('<span/>'));
            dest.append($('<div/>', { css: { 'float': 'right' } }).append(close));
            dest.append($('<div/>', { css: { 'float': 'left', padding: '8px 0' } }).append('<small>Drag to rotate, scroll to zoom</small>'));
            dest.append($('<div/>', { 'class': 'clear' }));

            canvas.addEventListener('mousedown',  onDown);
            canvas.addEventListener('touchstart', onDown, { passive: false });
            window.addEventListener('mousemove',  onMove);
            window.addEventListener('touchmove',  onMove, { passive: false });
            window.addEventListener('mouseup',    onUp);
            window.addEventListener('touchend',   onUp);
            canvas.addEventListener('wheel',      onWheel, { passive: false });

            if (!initGL())
            {
                gl = null;
                message('WebGL is not available in this browser.');
                return;
            }
        }

        if (!gl)
            return;

        var id   = ++loadId,
            kind = opt.type == 1 ? 'npc' : 'object';

        freeModel();
        redraw();
        message(LANG.tooltip_loading);

        getJSON(baseUrl() + '/models/' + kind + '/' + opt.displayId + '.json').then(function (disp)
        {
            return getJSON(baseUrl() + '/models/mesh/' + disp.mesh + '.json').then(function (mesh)
            {
                if (id != loadId)
                    return;

                message();
                buildModel(disp, mesh);
            });
        }).catch(function ()
        {
            if (id == loadId)
                message('No 3D model available.');
        });
    }

    ModelViewer.show = function (opt)
    {
        // items and item sets need character models with equipment, which the converter does not produce
        if (!opt || !opt.displayId || (opt.type != 1 && opt.type != 2))
            return;

        Lightbox.show('modelviewer3d', { onShow: onShow, onHide: function () { ++loadId; freeModel(); } }, opt);
    };
})();
