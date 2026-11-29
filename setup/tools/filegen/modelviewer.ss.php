<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');

if (!CLI)
    die('not in cli mode');


/*
 * Converts creature, gameobject and item models from the extracted client data into the files
 * static/js/modelviewer3d.js renders when the config MODELVIEWER_3D is enabled.
 *
 * Input (MPQ extract in setup/mpqdata/ or --datasrc, original folder names, model folders in <locale>/ or next to it):
 *   <locale>/DBFilesClient/{CreatureDisplayInfo,CreatureDisplayInfoExtra,CreatureModelData,GameObjectDisplayInfo,ItemDisplayInfo,CharSections,CharHairGeosets,CharacterFacialHairStyles}.dbc
 *   Creature/, Character/, World/, Item/ObjectComponents/ (*.m2, *00.skin, *.blp) and Textures/BakedNpcTextures/ (*.blp)
 *
 * Output:
 *   static/modelviewer/models/npc/<CreatureDisplayInfo.ID>.json
 *   static/modelviewer/models/object/<GameObjectDisplayInfo.ID>.json
 *   static/modelviewer/models/item/<ItemDisplayInfo.ID>.json     items with their own model (weapons, shields, helmets, shoulders, ...)
 *   static/modelviewer/models/mesh/<model path>.json      geometry of the highest LOD (.skin 00), bind pose
 *   static/modelviewer/textures2/<texture path>.png
 *
 * WMO gameobjects (large buildings, ships) are not converted. Armor that is only a texture on the character
 * (chest, legs, gloves, ...) has no model of its own and is skipped; helmets use the human male model.
 */

CLISetup::registerSetup("build", new class extends SetupScript
{
    protected array $info = array(
        'modelviewer' => [[], CLISetup::ARGV_PARAM, 'Convert creature, gameobject and item models from the client data for the 3D viewer (config: MODELVIEWER_3D). Runs only when named explicitly.']
    );

    public bool $isOptional = true;

    protected array $requiredDirs = array(
        'static/modelviewer/models/npc/',
        'static/modelviewer/models/object/',
        'static/modelviewer/models/item/',
        'static/modelviewer/models/mesh/',
        'static/modelviewer/textures2/'
    );

    private const string DEST = 'static/modelviewer/';

    // M2 texture types
    private const int TEX_HARDCODED = 0;
    private const int TEX_BODY      = 1;
    private const int TEX_ITEM      = 2;
    private const int TEX_HAIR      = 6;
    private const int TEX_MONSTER_1 = 11;

    private const int CHARSECTION_HAIR = 3;

    // Item/ObjectComponents/<dir>/: [dir, model file suffix]; helmets exist per race and gender
    private const array ITEM_MODEL_DIRS = [['Weapon', ''], ['Shield', ''], ['Head', '_HuM'], ['Shoulder', ''], ['Quiver', ''], ['Ammo', ''], ['Pouch', '']];

    private array $meshDone = [];                           // meshKey => bool
    private array $texDone  = [];                           // texKey => bool
    private bool  $force    = false;

    public function generate() : bool
    {
        // the conversion reads gigabytes of client data, so a plain --build does not pull it in
        if (!in_array('modelviewer', (array)CLISetup::getOpt('build')))
        {
            CLI::write('[modelviewer] skipped, run it with --build=modelviewer', CLI::LOG_INFO);
            return true;
        }

        $this->force = (bool)CLISetup::getOpt('force');

        $dbc = [];
        foreach (['CreatureDisplayInfo', 'CreatureDisplayInfoExtra', 'CreatureModelData', 'GameObjectDisplayInfo', 'ItemDisplayInfo', 'CharSections', 'CharHairGeosets', 'CharacterFacialHairStyles'] as $name)
        {
            if (!($dbc[$name] = $this->readDBC($name)))
            {
                CLI::write('[modelviewer] '.$name.'.dbc not found in '.CLISetup::$srcDir, CLI::LOG_ERROR);
                return false;
            }
        }

        $hairTex = $hairGeo = $facialGeo = [];
        foreach ($dbc['CharSections'] as [, $race, $sex, $section, $tex1, , , , $variation, $color])
            if ($section == self::CHARSECTION_HAIR && $tex1 !== '')
                $hairTex[$race][$sex][$variation][$color] = $tex1;

        foreach ($dbc['CharHairGeosets'] as [, $race, $sex, $variation, $geoset])
            $hairGeo[$race][$sex][$variation] = $geoset;

        foreach ($dbc['CharacterFacialHairStyles'] as [$race, $sex, $variation, $g1, $g2, $g3])
            $facialGeo[$race][$sex][$variation] = [100 + $g1, 300 + $g2, 200 + $g3];

        $models = [];
        foreach ($dbc['CreatureModelData'] as $id => $row)
            $models[$id] = $row[2];

        $nOk = $nSkip = 0;
        $total = count($dbc['CreatureDisplayInfo']);
        CLI::write('[modelviewer] converting '.$total.' creature displays');
        foreach ($dbc['CreatureDisplayInfo'] as $id => $row)
        {
            [, $modelId, , $extraId, $scale, , $skin1, $skin2, $skin3] = $row;

            if (empty($models[$modelId]) || !($mesh = $this->convertMesh($models[$modelId])))
            {
                $nSkip++;
                continue;
            }

            $dir  = dirname($mesh);
            $tex  = [];
            $geo  = null;
            foreach ([$skin1, $skin2, $skin3] as $i => $skin)
                if ($skin !== '' && ($t = $this->convertTexture($dir.'/'.$skin)))
                    $tex[self::TEX_MONSTER_1 + $i] = $t;

            if ($extraId && ($extra = $dbc['CreatureDisplayInfoExtra'][$extraId] ?? null))
            {
                [, $race, $sex, , , $hairStyle, $hairColor, $facialHair] = $extra;
                $bake = $extra[20];

                if ($bake !== '' && ($t = $this->convertTexture('Textures/BakedNpcTextures/'.$bake)))
                    $tex[self::TEX_BODY] = $t;

                if (($h = $hairTex[$race][$sex][$hairStyle][$hairColor] ?? null) && ($t = $this->convertTexture($h)))
                    $tex[self::TEX_HAIR] = $t;

                $geo = array_merge([0, $hairGeo[$race][$sex][$hairStyle] ?? 1], $facialGeo[$race][$sex][$facialHair] ?? [101, 301, 201]);
            }

            $out = ['mesh' => $mesh, 'tex' => (object)$tex, 'scale' => round($scale, 3)];
            if ($geo !== null)
                $out['geosets'] = array_values(array_unique($geo));

            if ($this->writeJson(self::DEST.'models/npc/'.$id.'.json', $out))
                $nOk++;

            if (($nOk + $nSkip) % 500 == 0)
                CLI::write(' - '.($nOk + $nSkip).'/'.$total, CLI::LOG_BLANK, true, true);
        }
        CLI::write('[modelviewer] creature displays: '.$nOk.' written, '.$nSkip.' without model data', CLI::LOG_OK);

        $nOk = $nSkip = 0;
        CLI::write('[modelviewer] converting '.count($dbc['GameObjectDisplayInfo']).' gameobject displays');
        foreach ($dbc['GameObjectDisplayInfo'] as $id => $row)
        {
            if ($row[1] === '' || preg_match('/\.wmo$/i', $row[1]) || !($mesh = $this->convertMesh($row[1])))
            {
                $nSkip++;
                continue;
            }

            if ($this->writeJson(self::DEST.'models/object/'.$id.'.json', ['mesh' => $mesh, 'tex' => new \stdClass(), 'scale' => 1]))
                $nOk++;
        }
        CLI::write('[modelviewer] gameobject displays: '.$nOk.' written, '.$nSkip.' without model data or WMO', CLI::LOG_OK);

        $nOk = $nSkip = 0;
        CLI::write('[modelviewer] converting '.count($dbc['ItemDisplayInfo']).' item displays');
        foreach ($dbc['ItemDisplayInfo'] as $id => [, $model1, $model2, $tex1, $tex2])
        {
            // left model (left shoulder, main weapon), else the right one
            [$model, $texture] = $model1 !== '' ? [$model1, $tex1] : [$model2, $tex2];
            if ($model === '')
            {
                $nSkip++;
                continue;
            }

            $mesh = null;
            $base = preg_replace('/\.(mdx|mdl|m2)$/i', '', $model);
            foreach (self::ITEM_MODEL_DIRS as [$dir, $suffix])
                if ($mesh = $this->convertMesh('Item/ObjectComponents/'.$dir.'/'.$base.$suffix))
                    break;

            if (!$mesh)
            {
                $nSkip++;
                continue;
            }

            $tex = [];
            if ($texture !== '' && ($t = $this->convertTexture(dirname($mesh).'/'.$texture)))
                $tex[self::TEX_ITEM] = $t;

            if ($this->writeJson(self::DEST.'models/item/'.$id.'.json', ['mesh' => $mesh, 'tex' => (object)$tex, 'scale' => 1]))
                $nOk++;
        }
        CLI::write('[modelviewer] item displays: '.$nOk.' written, '.$nSkip.' without a model of their own', CLI::LOG_OK);

        return true;
    }

    /** @return array<int, array> rows keyed by first column; string columns resolved where they look like string offsets of the named DBC */
    private function readDBC(string $name) : ?array
    {
        // per DBC: indizes of string columns
        $strCols = array(
            'CreatureDisplayInfo'       => [6, 7, 8],
            'CreatureDisplayInfoExtra'  => [20],
            'CreatureModelData'         => [2],
            'GameObjectDisplayInfo'     => [1],
            'ItemDisplayInfo'           => [1, 2, 3, 4],
            'CharSections'              => [4, 5, 6],
            'CharHairGeosets'           => [],
            'CharacterFacialHairStyles' => []
        );
        $floatCols = ['CreatureDisplayInfo' => [4]];

        $path = null;
        foreach (CLISetup::$locales as $loc)
        {
            foreach ($loc->gameDirs() as $dir)
            {
                $p = CLI::nicePath($name.'.dbc', CLISetup::$srcDir, $dir, 'DBFilesClient');
                if (CLISetup::fileExists($p))
                {
                    $path = $p;
                    break 2;
                }
            }
        }

        if (!$path || !($data = file_get_contents($path)) || substr($data, 0, 4) != 'WDBC')
            return null;

        [, $nRows, $nCols, $recSize] = unpack('V3', $data, 4);
        $strOffset = 20 + $nRows * $recSize;
        $rows      = [];

        for ($i = 0; $i < $nRows; $i++)
        {
            $row = array_values(unpack('V'.$nCols, $data, 20 + $i * $recSize));
            foreach ($strCols[$name] as $c)
            {
                $start   = $strOffset + $row[$c];
                $row[$c] = substr($data, $start, strpos($data, "\0", $start) - $start);
            }
            foreach ($floatCols[$name] ?? [] as $c)
                $row[$c] = unpack('g', pack('V', $row[$c]))[1];

            if ($name == 'CharacterFacialHairStyles')       // no id column
                $rows[] = $row;
            else
                $rows[$row[0]] = $row;
        }

        return $rows;
    }

    // client files may sit in the locale directory (setup/mpqdata/enus/Creature/...) or next to it
    private function findSource(string $file) : ?string
    {
        $dirs = [''];
        foreach (CLISetup::$locales as $loc)
            $dirs = array_merge($dirs, $loc->gameDirs());

        foreach (array_unique($dirs) as $dir)
        {
            $path = CLI::nicePath($file, CLISetup::$srcDir, $dir);
            if (CLISetup::fileExists($path))
                return $path;
        }

        return null;
    }

    private static function normalizePath(string $path) : string
    {
        return strtolower(str_replace('\\', '/', $path));
    }

    /** @return ?string mesh key (lowercase model path without extension) */
    private function convertMesh(string $modelPath) : ?string
    {
        $key = preg_replace('/\.(mdx|mdl|m2)$/', '', self::normalizePath($modelPath));
        if (isset($this->meshDone[$key]))
            return $this->meshDone[$key] ? $key : null;

        $this->meshDone[$key] = false;

        $out = self::DEST.'models/mesh/'.$key.'.json';
        if (!$this->force && file_exists($out))
        {
            $this->meshDone[$key] = true;
            return $key;
        }

        $m2File   = $this->findSource($key.'.m2');
        $skinFile = $this->findSource($key.'00.skin');
        if (!$m2File || !$skinFile)
            return null;

        $m2   = file_get_contents($m2File);
        $skin = file_get_contents($skinFile);
        if (substr($m2, 0, 4) != 'MD20' || substr($skin, 0, 4) != 'SKIN')
            return null;

        $arr = fn(string $d, int $o) : array => array_values(unpack('V2', $d, $o));

        // M2 header (WotLK, version 264)
        [$nVerts, $oVerts] = $arr($m2, 0x3C);
        [$nTex,   $oTex]   = $arr($m2, 0x50);
        [$nMat,   $oMat]   = $arr($m2, 0x70);
        [$nTexLU, $oTexLU] = $arr($m2, 0x80);

        $texLookup = $nTexLU ? array_values(unpack('v'.$nTexLU, $m2, $oTexLU)) : [];

        $textures = [];
        for ($i = 0; $i < $nTex; $i++)
        {
            ['type' => $type, 'len' => $len, 'ofs' => $ofs] = unpack('Vtype/Vflags/Vlen/Vofs', $m2, $oTex + $i * 16);
            $file = null;
            if ($type == self::TEX_HARDCODED && $len > 1)
                $file = $this->convertTexture(rtrim(substr($m2, $ofs, $len), "\0"));

            $textures[] = ['type' => $type, 'file' => $file];
        }

        $materials = [];
        for ($i = 0; $i < $nMat; $i++)
            $materials[] = array_values(unpack('v2', $m2, $oMat + $i * 4));

        // skin profile
        [$nSV,  $oSV]  = $arr($skin, 0x04);
        [$nIdx, $oIdx] = $arr($skin, 0x0C);
        [$nSub, $oSub] = $arr($skin, 0x1C);
        [$nBat, $oBat] = $arr($skin, 0x24);

        if (!$nSV || !$nIdx)
            return null;

        $pos = $nrm = $uv = [];
        $min = [INF, INF, INF];
        $max = [-INF, -INF, -INF];
        foreach (unpack('v'.$nSV, $skin, $oSV) as $vIdx)
        {
            if ($vIdx >= $nVerts)
                return null;

            // pos float[3], boneWeights uint8[4], boneIndices uint8[4], normal float[3], texCoords float[2][2]
            $v = array_values(unpack('g3p/x8/g3n/g2t', $m2, $oVerts + $vIdx * 48));
            for ($j = 0; $j < 3; $j++)
            {
                $pos[] = round($v[$j], 4);
                $nrm[] = round($v[3 + $j], 3);
                $min[$j] = min($min[$j], $v[$j]);
                $max[$j] = max($max[$j], $v[$j]);
            }
            $uv[] = round($v[6], 4);
            $uv[] = round($v[7], 4);
        }

        $submeshes = [];
        for ($i = 0; $i < $nSub; $i++)
            $submeshes[] = unpack('vid/vlevel/vvStart/vvCount/viStart/viCount', $skin, $oSub + $i * 48);

        $batches = [];
        for ($i = 0; $i < $nBat; $i++)
        {
            $b = unpack('Cflags/cprio/vshader/vsub/vgeoIdx/vcolor/vmat/vlayer/vtexCount/vtexCombo', $skin, $oBat + $i * 24);
            if (!($sm = $submeshes[$b['sub']] ?? null))
                continue;

            [$matFlags, $blend] = $materials[$b['mat']] ?? [0, 0];
            $batches[] = array(
                's' => $sm['iStart'] + ($sm['level'] << 16),
                'c' => $sm['iCount'],
                'g' => $sm['id'],
                't' => $texLookup[$b['texCombo']] ?? -1,
                'b' => $blend,
                'f' => $matFlags,
                'l' => $b['layer'],
                'p' => $b['prio']
            );
        }

        $json = array(
            'v'   => $pos,
            'n'   => $nrm,
            'uv'  => $uv,
            'i'   => array_values(unpack('v'.$nIdx, $skin, $oIdx)),
            'b'   => $batches,
            'tex' => $textures,
            'box' => [array_map(fn($x) => round($x, 3), $min), array_map(fn($x) => round($x, 3), $max)]
        );

        if (!$this->writeJson($out, $json))
            return null;

        $this->meshDone[$key] = true;
        return $key;
    }

    /** @return ?string texture key (lowercase texture path without extension) */
    private function convertTexture(string $texPath) : ?string
    {
        $key = preg_replace('/\.blp$/', '', self::normalizePath($texPath));
        if (isset($this->texDone[$key]))
            return $this->texDone[$key] ? $key : null;

        $this->texDone[$key] = false;

        $out = self::DEST.'textures2/'.$key.'.png';
        if (!$this->force && file_exists($out))
        {
            $this->texDone[$key] = true;
            return $key;
        }

        if (!($src = $this->findSource($key.'.blp')))
            return null;

        $blp = new BLP2File($src);
        if ($blp->error || !($im = $blp->exportGD()))
        {
            CLI::write('[modelviewer] '.$src.': '.($blp->error ?: 'unreadable BLP'), CLI::LOG_WARN);
            return null;
        }

        imagesavealpha($im, true);
        if (!Util::writeDir(dirname($out)) || !imagepng($im, $out, 6))
            return null;

        $this->texDone[$key] = true;
        return $key;
    }

    private function writeJson(string $file, array $data) : bool
    {
        if (!Util::writeDir(dirname($file)))
            return false;

        return file_put_contents($file, json_encode($data, JSON_UNESCAPED_SLASHES)) !== false;
    }
});

?>
