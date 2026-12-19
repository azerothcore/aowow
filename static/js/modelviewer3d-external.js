/*
 * External source for modelviewer3d.js (config MODELVIEWER_SOURCE = 1), loaded before it.
 * Draws the models with Wowhead's ZamModelViewer, loading the script from g_modelViewer3dExternal.scriptUrl and the
 * meta/*.json, mo3/*.mo3 and texture files from the content path g_modelViewer3dExternal.dataUrl.
 * window.ModelViewer3DExternal has the interface of the Viewer in modelviewer3d.js: load(), loadItem() and free(),
 * plus characterToggle() and animationSelect() for the controls only this source supports.
 */

(function ()
{
    var cfg = window.g_modelViewer3dExternal;
    if (!cfg || !cfg.scriptUrl || !cfg.dataUrl)
        return;

    // ZamModelViewer model types
    var MT_WEAPON      = 1,
        MT_HELMET      = 2,
        MT_SHOULDER    = 4,
        MT_NPC         = 8,
        MT_CHARACTER   = 16,
        MT_OBJECT      = 64,

        KIND_TYPES     = { npc: MT_NPC, object: MT_OBJECT },
        WEAPON_SLOTS   = [13, 14, 15, 17, 21, 22, 23, 25, 26],
        // shirt, chest, waist, legs, feet, wrists, hands, back, tabard, robe: always shown on a character
        WORN_SLOTS     = [4, 5, 6, 7, 8, 9, 10, 16, 19, 20],
        // inventory types whose meta file the viewer reads from meta/armor/<slot>/ instead of meta/item/
        ARMOR_META     = [1, 3, 4, 5, 6, 7, 8, 9, 10, 16, 19, 20],
        // customization options sent to the viewer, each set to its first choice
        CHAR_OPTIONS   = ['Face', 'Skin Color', 'Hair Style', 'Hair Color', 'Facial Hair', 'Mustache', 'Beard', 'Sideburns', 'Face Shape', 'Eyebrow',
                          'Jaw Features', 'Face Features', 'Skin Type', 'Ears', 'Horns', 'Blindfold', 'Tattoo', 'Eye Color', 'Tattoo Color', 'Armbands',
                          'Jewelry Color', 'Bracelets', 'Necklace', 'Earring'],
        STORAGE_ON_CHAR = 'aowow_modelviewer3d_on_character',
        DEFAULT_ANIM   = 'Stand',
        // the viewer adds this to the end of every model's animation list; it is not an animation of the model
        FAKE_ANIMS     = ['DressingRoom'],
        ANIM_POLL_MS   = 100,
        ANIM_POLL_MAX  = 600;                               // stop waiting for the model after a minute

    var STRINGS = {
        enus: { noModel: 'No 3D model available.',       onChar: 'Show on character' },
        dede: { noModel: 'Kein 3D-Modell verfügbar.',    onChar: 'Am Charakter anzeigen' },
        frfr: { noModel: 'Aucun modèle 3D disponible.',  onChar: 'Afficher sur le personnage' },
        eses: { noModel: 'No hay modelo 3D disponible.', onChar: 'Mostrar en el personaje' },
        ruru: { noModel: '3D-модель недоступна.',        onChar: 'Показать на персонаже' },
        zhcn: { noModel: '没有可用的3D模型。',             onChar: '在角色上显示' }
    };

    function str(key)
    {
        var loc = STRINGS.enus;
        try { loc = STRINGS[Locale.getName()] || loc; } catch (e) { }

        return loc[key];
    }

    // weapons, helmets and shoulders have a model of their own and can also be shown on a character
    function standaloneType(slot)
    {
        if (WEAPON_SLOTS.indexOf(slot) != -1)
            return MT_WEAPON;
        if (slot == 1)
            return MT_HELMET;
        if (slot == 3)
            return MT_SHOULDER;

        return 0;
    }

    var onCharacter = false;
    try { onCharacter = localStorage.getItem(STORAGE_ON_CHAR) == '1'; } catch (e) { }

    var scriptLoad = null;
    function loadScript()
    {
        if (!scriptLoad)
        {
            scriptLoad = new Promise(function (resolve, reject)
            {
                // globals the viewer expects from wowhead.com; aowow itself uses $WH
                if (!window.WH)
                    window.WH = { debug: function () { }, defaultAnimation: DEFAULT_ANIM, WebP: { getImageExtension: function () { return '.webp'; } } };

                if (window.ZamModelViewer)
                    return resolve();

                var s = document.createElement('script');
                s.src     = cfg.scriptUrl;
                s.onload  = function () { window.ZamModelViewer ? resolve() : reject(); };
                s.onerror = reject;
                document.head.appendChild(s);
            });
            scriptLoad.catch(function () { scriptLoad = null; });
        }

        return scriptLoad;
    }

    var fileCache = {};
    function getFile(path)
    {
        if (!fileCache[path])
        {
            fileCache[path] = fetch(cfg.dataUrl + path).then(function (r)
            {
                if (!r.ok)
                    throw new Error(path + ': ' + r.status);

                return r.json();
            });
            fileCache[path].catch(function () { delete fileCache[path]; });
        }

        return fileCache[path];
    }

    // the host answers 404 for displays it has no model for
    function exists(path)
    {
        return getFile(path).then(function () { return true; }, function () { return false; });
    }

    function charOptions(race, sex)
    {
        return getFile('meta/charactercustomization/' + (race * 2 - 1 + sex) + '.json').then(function (json)
        {
            var opts = (json.data || json).Options || [], ret = [];
            CHAR_OPTIONS.forEach(function (name)
            {
                for (var i = 0; i < opts.length; i++)
                    if (opts[i].Name == name && opts[i].Choices && opts[i].Choices.length)
                        return ret.push({ optionId: opts[i].Id, choiceId: opts[i].Choices[0].Id });
            });

            return ret;
        });
    }

    // animation names as in AnimationData.dbc ("AttackUnarmed", "Attack1H") with spaces between the words
    function animLabel(name)
    {
        return name.replace(/([a-z])([A-Z0-9])/g, '$1 $2');
    }

    // the viewer draws into a div of the canvas size; the canvas itself stays hidden
    function ExternalViewer(canvas, opts)
    {
        var w        = parseInt(canvas.style.width) || canvas.width,
            h        = parseInt(canvas.style.height) || canvas.height,
            box      = $('<div/>', { css: { width: w + 'px', height: h + 'px' } }).insertBefore(canvas),
            zam      = null,
            loadId   = 0,
            animSel  = null,
            animName = DEFAULT_ANIM,
            animKey  = '',                                  // model the animation was picked for; a race or gender change keeps it
            animPoll = 0;

        $(canvas).hide();

        // the viewer cancels mousedown on its canvas, so a dropdown under the model would keep the focus while the model is
        // dragged, and Home, Page Up or the arrow keys pressed after that would switch the animation or the race
        ['mousedown', 'touchstart'].forEach(function (e)
        {
            box[0].addEventListener(e, function ()
            {
                var el = document.activeElement;
                if (el && el != document.body && !box[0].contains(el))
                    el.blur();
            }, { capture: true, passive: true });
        });

        function free()
        {
            clearInterval(animPoll);
            if (animSel)
                animSel.empty().hide();

            if (zam)
                zam.destroy();

            zam = null;
            box.empty();
        }

        function animFor(key)
        {
            if (key != animKey)
                animName = DEFAULT_ANIM;

            animKey = key;
        }

        function zamCall(method, args)
        {
            try { return zam ? zam.method(method, args) : null; } catch (e) { return null; }
        }

        // names of the animations in the loaded model file, sorted by name
        function animList()
        {
            var n = zamCall('getNumAnimations') || 0, names = [];
            for (var i = 0; i < n; i++)
            {
                var a = zamCall('getAnimation', [i]);
                if (a && FAKE_ANIMS.indexOf(a) == -1 && names.indexOf(a) == -1)
                    names.push(a);
            }

            return names.sort(function (a, b) { return $WH.strcmp(animLabel(a), animLabel(b)); });
        }

        function fillAnimations(names)
        {
            // never another entry of a longer list: the first one by name is usually an attack. Without Stand the model keeps
            // the pose the viewer loaded it in and the dropdown shows no animation, unless the model has only one
            if (names.indexOf(animName) == -1)
                animName = names.indexOf(DEFAULT_ANIM) != -1 ? DEFAULT_ANIM : (names.length == 1 ? names[0] : '');

            // the viewer starts every model with Stand
            if (animName && animName != DEFAULT_ANIM)
                zamCall('setAnimation', [animName]);

            if (!animSel)
                return;

            animSel.empty();
            names.forEach(function (a) { animSel.append($('<option/>', { val: a, text: animLabel(a) })); });
            animSel.val(animName).toggle(names.length > 1);
        }

        // the model files load after the viewer is created and it has no load callback
        function watchAnimations(id)
        {
            var tries = 0;

            clearInterval(animPoll);
            animPoll = setInterval(function ()
            {
                if (id != loadId || !zam || ++tries > ANIM_POLL_MAX)
                    return clearInterval(animPoll);

                if (!zamCall('isLoaded'))
                    return;

                clearInterval(animPoll);

                var names = animList();
                if (names.length)
                    fillAnimations(names);
            }, ANIM_POLL_MS);
        }

        function show(id, models, extra)
        {
            if (id != loadId)
                return false;

            free();
            opts.message();
            zam = new ZamModelViewer($.extend({ type: 2, contentPath: cfg.dataUrl, container: box, aspect: w / h, hd: false, models: models }, extra));
            watchAnimations(id);

            return true;
        }

        function noModel(id)
        {
            if (id == loadId)
            {
                free();
                opts.message(str('noModel'));
            }

            return false;
        }

        this.load = function (kind, displayId)
        {
            var id = ++loadId;

            animFor(kind + displayId);

            return Promise.all([loadScript(), exists('meta/' + kind + '/' + displayId + '.json')]).then(function (r)
            {
                return r[1] ? show(id, { type: KIND_TYPES[kind], id: displayId }) : noModel(id);
            }).catch(function () { return noModel(id); });
        };

        this.loadItem = function (displayId, slot, race, sex)
        {
            var id     = ++loadId,
                type   = standaloneType(slot),
                onChar = WORN_SLOTS.indexOf(slot) != -1 || (type && onCharacter),
                meta   = function (d) { return (ARMOR_META.indexOf(slot) != -1 ? 'meta/armor/' + slot + '/' : 'meta/item/') + d + '.json'; },
                page   = window.g_modelViewer3d || {},
                retail = page.displayId == displayId ? page.retailDisplayId : 0;

            animFor('item' + displayId);

            if (!type && !onChar)
                return Promise.resolve(noModel(id));

            // the 3.3.5 displayId if the host has it, else the item's retail displayId
            return loadScript().then(function () { return exists(meta(displayId)); }).then(function (ok)
            {
                if (ok || !retail || retail == displayId)
                    return ok ? displayId : 0;

                return exists(meta(retail)).then(function (ok) { return ok ? retail : 0; });
            }).then(function (d)
            {
                if (!d)
                    return noModel(id);

                if (!onChar)
                    return show(id, { type: type, id: d });

                return charOptions(race, sex).then(function (options)
                {
                    return show(id, { type: MT_CHARACTER, id: race * 2 - 1 + sex }, { items: [[slot, d]], charCustomization: { options: options } });
                });
            }).catch(function () { return noModel(id); });
        };

        // checkbox to show a weapon, helmet or shoulders on a character, with the race and gender selects below it
        this.characterToggle = function (slot, selects, reload)
        {
            if (!standaloneType(slot))
                return null;

            var check = $('<input/>', { type: 'checkbox', id: 'modelviewer3d-on-character' }).prop('checked', onCharacter);

            selects.toggle(onCharacter);
            check.on('change', function ()
            {
                onCharacter = check.prop('checked');
                try { localStorage.setItem(STORAGE_ON_CHAR, onCharacter ? '1' : '0'); } catch (e) { }

                selects.toggle(onCharacter);
                reload();
            });

            return $('<div/>', { css: { 'text-align': 'center', margin: '6px 0 0' } }).append(check, $('<label/>', { 'for': 'modelviewer3d-on-character', text: ' ' + str('onChar') }), selects);
        };

        // dropdown with the animations of the shown model; hidden while the model has less than two
        this.animationSelect = function ()
        {
            if (!animSel)
            {
                animSel = $('<select/>', { 'aria-label': LANG.animation, title: LANG.animation }).hide();
                animSel.on('change', function ()
                {
                    animName = animSel.val();
                    zamCall('setAnimation', [animName]);
                });
            }

            return animSel;
        };

        this.free = function ()
        {
            loadId++;
            animKey = '';                                   // reopening the same model starts at Stand again
            free();
        };
    }

    window.ModelViewer3DExternal = ExternalViewer;
})();
