<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * External source for the 3D viewer (MODELVIEWER_SOURCE = 1): Wowhead's ZamModelViewer, loaded from
 * MODELVIEWER_EXT_SCRIPT_URL, reading meta/*.json, mo3/*.mo3 and textures from MODELVIEWER_EXT_DATA_URL.
 * Both URLs are empty by default; until they are set the local source is used.
 * static/js/modelviewer3d-external.js plugs it into the viewer UI of modelviewer3d.js.
 */
class ModelViewer3DExternal
{
    public const int SOURCE = 1;

    // inventory types the external viewer can show: weapons, helmet, shoulders and armor worn by a character
    private const array ITEM_SLOTS = [INVTYPE_HEAD, INVTYPE_SHOULDERS, INVTYPE_BODY, INVTYPE_CHEST, INVTYPE_WAIST, INVTYPE_LEGS, INVTYPE_FEET, INVTYPE_WRISTS, INVTYPE_HANDS,
                                      INVTYPE_WEAPON, INVTYPE_SHIELD, INVTYPE_RANGED, INVTYPE_CLOAK, INVTYPE_2HWEAPON, INVTYPE_TABARD, INVTYPE_ROBE, INVTYPE_WEAPONMAINHAND,
                                      INVTYPE_WEAPONOFFHAND, INVTYPE_HOLDABLE, INVTYPE_THROWN, INVTYPE_RANGEDRIGHT];

    public static function enabled() : bool
    {
        return Cfg::get('MODELVIEWER_SOURCE') == self::SOURCE && Cfg::get('MODELVIEWER_EXT_SCRIPT_URL') && Cfg::get('MODELVIEWER_EXT_DATA_URL');
    }

    /**
     * @param array $button data for BUTTON_VIEW3D as built by ModelViewer3D::button()
     * @return array|false the button data, with the item's retail displayId when it has one; false if this item can't be shown
     */
    public static function button(int $type, int $typeId, array $button) : array|false
    {
        if ($type != Type::ITEM)
            return $button;

        if (!in_array($button['slot'], self::ITEM_SLOTS))
            return false;

        // the external data has retail displayIds; used when it has nothing for the 3.3.5 one
        if ($retail = DB::Aowow()->selectCell('SELECT `displayId` FROM ::items_retail_display WHERE `id` = %i', $typeId))
            $button['retailDisplayId'] = (int)$retail;

        return $button;
    }

    /**
     * @return array script definitions for TemplateResponse::addScript(), to load before js/modelviewer3d.js
     */
    public static function scripts() : array
    {
        $cfg = ['scriptUrl' => Cfg::get('MODELVIEWER_EXT_SCRIPT_URL'), 'dataUrl' => rtrim(Cfg::get('MODELVIEWER_EXT_DATA_URL'), '/').'/'];

        return array(
            [SC_JS_STRING, 'var g_modelViewer3dExternal = '.Util::toJSON($cfg).';'],
            [SC_JS_FILE,   'js/modelviewer3d-external.js']
        );
    }
}

?>
