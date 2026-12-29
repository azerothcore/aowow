<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * 3D model below Quick Facts and "View in 3D" for NPC, object, item and spell pages, rendered by static/js/modelviewer3d.js.
 * Off unless the config MODELVIEWER_3D is set. Model files come from `php aowow --build=modelviewer`
 * and are served from MODELVIEWER_URL, or from STATIC_URL/modelviewer when that is empty.
 * With MODELVIEWER_SOURCE = 1 the models come from an external ZamModelViewer host instead, see ModelViewer3DExternal.
 */
class ModelViewer3D
{
    private const string LOCAL_DIR = 'static/modelviewer/models/';

    // Type => [model dir, ModelViewer.show() type]
    private const array KINDS = array(
        Type::NPC    => ['npc',    1],
        Type::OBJECT => ['object', 2],
        Type::ITEM   => ['item',   3]
    );

    /**
     * @param int $slot item inventory type; decides between the item's own model and the item worn by a character
     * @return array|false data for BUTTON_VIEW3D; false keeps the button disabled
     */
    public static function button(int $type, int $typeId, int $displayId, int $slot = 0) : array|false
    {
        if (!Cfg::get('MODELVIEWER_3D') || $displayId <= 0)
            return false;

        if (!isset(self::KINDS[$type]))
            return false;

        [$kind, $jsType] = self::KINDS[$type];

        $external = ModelViewer3DExternal::enabled();

        // with local files we know up front whether a model exists for this display
        if (!$external && !Cfg::get('MODELVIEWER_URL') && !file_exists(self::LOCAL_DIR.$kind.'/'.$displayId.'.json'))
            return false;

        $button = ['type' => $jsType, 'typeId' => $typeId, 'displayId' => $displayId];
        if ($type == Type::ITEM)
            $button['slot'] = $slot;

        return $external ? ModelViewer3DExternal::button($type, $typeId, $button) : $button;
    }

    /**
     * @param array $effects effIdx => model, as from SpellList::getModelInfo() for one spell
     * @return array|false button data for the first effect with a model
     */
    public static function spellButton(array $effects) : array|false
    {
        foreach ($effects as $model)
            if ($button = self::button($model['type'], $model['typeId'] ?? 0, $model['displayId']))
                return $button;

        return false;
    }

    /**
     * @param array $button result of button()
     * @return array script definitions for TemplateResponse::addScript()
     */
    public static function scripts(array $button) : array
    {
        $url = rtrim(Cfg::get('MODELVIEWER_URL'), '/') ?: Cfg::get('STATIC_URL').'/modelviewer';

        $cfg = ['url' => $url, 'type' => $button['type'], 'displayId' => $button['displayId'], 'slot' => $button['slot'] ?? 0];
        if (isset($button['retailDisplayId']))
            $cfg['retailDisplayId'] = $button['retailDisplayId'];

        return array_merge(
            ModelViewer3DExternal::enabled() ? ModelViewer3DExternal::scripts() : [],
            [[SC_JS_STRING, 'var g_modelViewer3d = '.Util::toJSON($cfg).';'], [SC_JS_FILE, 'js/modelviewer3d.js']]
        );
    }
}

?>
