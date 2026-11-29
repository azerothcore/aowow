<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * "View in 3D" for NPC and object pages, rendered by static/js/modelviewer3d.js.
 * Off unless the config MODELVIEWER_3D is set. Model files come from `php aowow --build=modelviewer`
 * and are served from MODELVIEWER_URL, or from STATIC_URL/modelviewer when that is empty.
 */
class ModelViewer3D
{
    private const string LOCAL_DIR = 'static/modelviewer/models/';

    /**
     * @return array|false data for BUTTON_VIEW3D; false keeps the button disabled
     */
    public static function button(int $type, int $typeId, int $displayId) : array|false
    {
        if (!Cfg::get('MODELVIEWER_3D') || $displayId <= 0)
            return false;

        $kind = match ($type)
        {
            Type::NPC    => 'npc',
            Type::OBJECT => 'object',
            default      => null
        };

        if (!$kind)
            return false;

        // with local files we know up front whether a model exists for this display
        if (!Cfg::get('MODELVIEWER_URL') && !file_exists(self::LOCAL_DIR.$kind.'/'.$displayId.'.json'))
            return false;

        return ['type' => $type == Type::NPC ? 1 : 2, 'typeId' => $typeId, 'displayId' => $displayId];
    }

    /**
     * @return array script definitions for TemplateResponse::addScript()
     */
    public static function scripts() : array
    {
        $url = rtrim(Cfg::get('MODELVIEWER_URL'), '/') ?: Cfg::get('STATIC_URL').'/modelviewer';

        return array(
            [SC_JS_STRING, 'var g_modelViewer3d = '.Util::toJSON(['url' => $url]).';'],
            [SC_JS_FILE,   'js/modelviewer3d.js']
        );
    }
}

?>
