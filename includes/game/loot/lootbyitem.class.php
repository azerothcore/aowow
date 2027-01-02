<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


class LootByItem extends Loot
{
    public const int ITEM_CONTAINED     = 0;
    public const int ITEM_DISENCHANTED  = 1;
    public const int ITEM_PROSPECTED    = 2;
    public const int ITEM_MILLED        = 3;
    public const int NPC_DROPPED        = 4;
    public const int NPC_PICKPOCKETED   = 5;
    public const int NPC_SKINNED        = 6;
    public const int NPC_MINED          = 7;
    public const int NPC_SALVAGED       = 8;
    public const int NPC_GATHERED       = 9;
    public const int QUEST_REWARD       = 10;
    public const int ZONE_FISHED        = 11;
    public const int OBJECT_CONTAINED   = 12;
    public const int OBJECT_MINED       = 13;
    public const int OBJECT_GATHERED    = 14;
    public const int OBJECT_FISHED      = 15;
    public const int SPELL_CREATED      = 16;
    public const int ACHIEVEMENT_REWARD = 17;

    private array  $refLoot       = [];                     // [reference id => [chance, multiplier, [min, max]]] best way to get the item from a reference
    private array  $listviewTabs  = array(
    //  [fileName, tabData, tabName, tabId, extraCols, hiddenCols, visibleCols]
        self::NPC_DROPPED        => [Type::NPC,         [], '$LANG.tab_droppedby',        'dropped-by',              [], [], []],
        self::QUEST_REWARD       => [Type::QUEST,       [], '$LANG.tab_rewardfrom',       'reward-from-quest',       [], [], []],
        self::ITEM_CONTAINED     => [Type::ITEM,        [], '$LANG.tab_containedin',      'contained-in-item',       [], [], []],
        self::OBJECT_CONTAINED   => [Type::OBJECT,      [], '$LANG.tab_containedin',      'contained-in-object',     [], [], []],
        self::NPC_PICKPOCKETED   => [Type::NPC,         [], '$LANG.tab_pickpocketedfrom', 'pickpocketed-from',       [], [], []],
        self::NPC_SKINNED        => [Type::NPC,         [], '$LANG.tab_skinnedfrom',      'skinned-from',            [], [], []],
        self::ITEM_DISENCHANTED  => [Type::ITEM,        [], '$LANG.tab_disenchantedfrom', 'disenchanted-from',       [], [], []],
        self::ITEM_PROSPECTED    => [Type::ITEM,        [], '$LANG.tab_prospectedfrom',   'prospected-from',         [], [], []],
        self::ITEM_MILLED        => [Type::ITEM,        [], '$LANG.tab_milledfrom',       'milled-from',             [], [], []],
        self::NPC_MINED          => [Type::NPC,         [], '$LANG.tab_minedfromnpc',     'mined-from-npc',          [], [], []],
        self::NPC_SALVAGED       => [Type::NPC,         [], '$LANG.tab_salvagedfrom',     'salvaged-from',           [], [], []],
        self::NPC_GATHERED       => [Type::NPC,         [], '$LANG.tab_gatheredfromnpc',  'gathered-from-npc',       [], [], []],
        self::OBJECT_MINED       => [Type::OBJECT,      [], '$LANG.tab_minedfrom',        'mined-from-object',       [], [], []],
        self::OBJECT_GATHERED    => [Type::OBJECT,      [], '$LANG.tab_gatheredfrom',     'gathered-from-object',    [], [], []],
        self::ZONE_FISHED        => [Type::ZONE,        [], '$LANG.tab_fishedin',         'fished-in-zone',          [], [], []],
        self::OBJECT_FISHED      => [Type::OBJECT,      [], '$LANG.tab_fishedin',         'fished-in-object',        [], [], []],
        self::SPELL_CREATED      => [Type::SPELL,       [], '$LANG.tab_createdby',        'created-by',              [], [], []],
        self::ACHIEVEMENT_REWARD => [Type::ACHIEVEMENT, [], '$LANG.tab_rewardfrom',       'reward-from-achievement', [], [], []]
    );
    private string $queryTemplate =
       'SELECT    lt1.`entry`                                          AS "entry",
                  IF(lt1.`reference` = 0, 0, 1)                        AS "isRef",
                  IF(lt1.`reference` = 0, lt1.`item`, lt1.`reference`) AS "item",
                  lt1.`chance`                                         AS "chance",
                  SUM(IF(lt2.`chance` = 0, 1, 0))                      AS "nZeroItems",
                  SUM(IF(lt2.`reference` = 0, lt2.`chance`, 0))        AS "sumChance",
                  IF(lt1.`groupid` > 0, 1, 0)                          AS "isGrouped",
                  IF(lt1.`reference` = 0, lt1.`mincount`, 1)           AS "min",
                  IF(lt1.`reference` = 0, lt1.`maxcount`, 1)           AS "max",
                  IF(lt1.`reference` > 0, lt1.`maxcount`, 1)           AS "multiplier"
        FROM      %n lt1
        LEFT JOIN %n lt2 ON lt1.`entry` = lt2.`entry` AND lt1.`groupid` = lt2.`groupid`
        WHERE     %and
        GROUP BY  lt1.`entry`, lt1.`item`, lt1.`reference`, lt1.`groupid`';

    /**
     * @param  int $entry   item id to find loot container for
     * @return void
     */
    public function __construct(private int $entry)
    {

    }

    /**
     * iterate over result set
     *
     * @return iterable [tabIdx => [lvTemplate, lvData]]
     */
    public function &iterate() : \Generator
    {
        reset($this->results);

        foreach ($this->results as $k => [, $tabData])
            if ($tabData['data'])                           // only yield tabs with content
                yield $k => $this->results[$k];
    }

    /**
     * calculate chance and stack info and apply to loot rows
     * an entry can have several rows that give the item. Use the one with the highest chance
     *
     * @param  array $refs      loot rows to apply chance + stack info to
     * @param  bool  $isRefLoot [optional] rows are from the reference table: save them for the rows using these references
     * @return array [entry => stack+chance-info]
     */
    private function calcChance(array $refs, bool $isRefLoot = false) : array
    {
        $result = [];

        foreach ($refs as $ref)
        {
            $rId = $ref['entry'];

            // check for possible database inconsistencies
            if (!$ref['chance'] && !$ref['isGrouped'])
                Log::info('Loot by Item: Ungrouped Item/Ref '.$ref['item'].' has 0% chance assigned!');

            if ($ref['isGrouped'] && $ref['sumChance'] > 100)
                Log::info('Loot by Item: Group with Item/Ref '.$ref['item'].' has '.number_format($ref['sumChance'], 2).'% total chance! Some items cannot drop!');

            if ($ref['isGrouped'] && $ref['sumChance'] >= 100 && !$ref['chance'])
                Log::info('Loot by Item: Item/Ref '.$ref['item'].' with adaptive chance cannot drop. Group already at 100%!');

            $chance = abs($ref['chance'] ?: (100 - $ref['sumChance']) / $ref['nZeroItems']) / 100;
            $stack  = [$ref['min'], $ref['max']];

            // apply chance and stack inherited from the reference
            if ($ref['isRef'] && isset($this->refLoot[$ref['item']]))
            {
                [$refChance, $multiplier, $stack] = $this->refLoot[$ref['item']];

                $chance *= $refChance;
                $chance  = 1 - pow(1 - $chance, $multiplier);
            }

            // save for parent-ref
            if ($isRefLoot && (!isset($this->refLoot[$rId]) || self::isBetter($chance, $stack, $this->refLoot[$rId][0], $this->refLoot[$rId][2])))
                $this->refLoot[$rId] = [$chance, $ref['multiplier'], $stack];

            if (isset($result[$rId]) && !self::isBetter($chance, $stack, $result[$rId]['percent'], $result[$rId]['stack']))
                continue;

            $result[$rId] = array(
                'percent' => $chance,
                'stack'   => $stack,
                'count'   => $chance * 10000                // out of 10000; not rounded as the percent column shows ?? for 0
            );

            if ($_ = self::buildStack(...$stack))
                $result[$rId]['pctstack'] = $_;
        }

        return $result;
    }

    /**
     * compare two ways to get the item: higher chance first, then larger stack
     *
     * @param  float $chance
     * @param  array $stack         [min, max]
     * @param  float $otherChance
     * @param  array $otherStack    [min, max]
     * @return bool  first one is better
     */
    private static function isBetter(float $chance, array $stack, float $otherChance, array $otherStack) : bool
    {
        return [$chance, $stack[1], $stack[0]] > [$otherChance, $otherStack[1], $otherStack[0]];
    }

    /**
     * get bit used by listviews for a difficulty
     *
     * @param  int $mapType     1: dungeon; 2: raid
     * @param  int $difficulty  counted from 0
     * @return int modes.mode bit
     */
    private static function getModeBit(int $mapType, int $difficulty) : int
    {
        return $mapType == 1 ? 1 << (1 - $difficulty) : 1 << (3 + $difficulty);
    }

    /**
     * get difficulties in which creatures or objects are spawned
     *
     * @param  string $spawnTable   ::creature_spawns or ::objects_spawns
     * @param  array  $ids          creature or object ids
     * @return array  [id => [[mapType, difficulty], ..]]; empty list: spawned, but without difficulties; id not set: no known spawn
     */
    private function getSpawnedDifficulties(string $spawnTable, array $ids) : array
    {
        $spawns = DB::Aowow()->selectAssoc(
           'SELECT DISTINCT s.`typeId` AS "id", z.`type` AS "zoneType", s.`spawnMask`
            FROM   %n s
            JOIN   ::zones z ON z.`id` = s.`areaId`
            WHERE  s.`typeId` IN %in',
            $spawnTable, $ids
        );

        $result = [];
        foreach ($spawns ?: [] as ['id' => $id, 'zoneType' => $zoneType, 'spawnMask' => $mask])
        {
            $result[$id] ??= [];

            [$mapType, $allowed] = match ((int)$zoneType)
            {
                MAP_TYPE_DUNGEON_HC    => [1, 0x3],
                MAP_TYPE_MMODE_RAID    => [2, 0x3],
                MAP_TYPE_MMODE_RAID_HC => [2, 0xF],
                default                => [0, 0x0]
            };

            // spawns created by scripts have no mask -> assume all difficulties
            // check each spawn on its own; the creature may also have a normal spawn with a mask
            $mask = ((int)$mask & $allowed) ?: $allowed;

            for ($i = 0; $i < 4; $i++)
                if ($mask & (1 << $i))
                    $result[$id][$mapType.':'.$i] = [$mapType, $i];
        }

        return array_map(array_values(...), $result);
    }

    /**
     * get difficulties in which a creature is found
     *
     * @param  int   $npcId     base creature
     * @param  array $versions  [1 => id, 2 => id, 3 => id] difficulty versions; 0 if unused
     * @param  int   $maxLevel  max level of the base creature
     * @param  array $spawned   result of getSpawnedDifficulties
     * @return array [[mapType, difficulty], ..]
     */
    private function getNpcDifficulties(int $npcId, array $versions, int $maxLevel, array $spawned) : array
    {
        if (isset($spawned[$npcId]))
            return $spawned[$npcId];

        // no known spawn -> guess from the difficulty versions
        if (!array_filter($versions))
            return [];

        if ($versions[2] || $versions[3])
        {
            if ($maxLevel < 80)                             // level brackets of Alterac Valley
                return [];

            $result = [[2, 0], [2, 1]];
            if ($versions[2])
                $result[] = [2, 2];
            if ($versions[3])
                $result[] = [2, 3];

            return $result;
        }

        return $maxLevel >= 83 ? [[2, 0], [2, 1]] : [[1, 0], [1, 1]];
    }

    /**
     * get creature used by the server for a difficulty. See Creature::InitEntry() in AzerothCore
     *
     * @param  int   $npcId       base creature
     * @param  array $versions    [1 => id, 2 => id, 3 => id] difficulty versions; 0 if unused
     * @param  int   $mapType     1: dungeon; 2: raid
     * @param  int   $difficulty  counted from 0
     * @return int   creature id
     */
    private function getNpcVersion(int $npcId, array $versions, int $mapType, int $difficulty) : int
    {
        while ($difficulty > 0)
        {
            if ($versions[$difficulty])
                return $versions[$difficulty];

            $difficulty -= $mapType == 2 && $difficulty > 1 ? 2 : 1;
        }

        return $npcId;
    }

    /**
     * get difficulties in which objects are found
     *
     * @param  array $ids   object ids
     * @return array [id => modes.mode]
     */
    private function getObjectModes(array $ids) : array
    {
        $result = array_fill_keys($ids, 0);

        $versions = DB::Aowow()->selectAssoc(
           'SELECT `normal10`, `normal25`, `heroic10`, `heroic25`, `mapType`
            FROM   ::objectdifficulty
            WHERE  `normal10` IN %in OR `normal25` IN %in OR
                   `heroic10` IN %in OR `heroic25` IN %in',
            $ids, $ids, $ids, $ids
        );

        foreach ($versions ?: [] as $row)
            foreach (['normal10', 'normal25', 'heroic10', 'heroic25'] as $difficulty => $column)
                if (isset($result[$row[$column]]))
                    $result[$row[$column]] |= self::getModeBit($row['mapType'], $difficulty);

        // not a difficulty version
        if ($ids = array_keys($result, 0, true))
            foreach ($this->getSpawnedDifficulties('::objects_spawns', $ids) as $id => $difficulties)
                foreach ($difficulties as [$mapType, $difficulty])
                    $result[$id] |= self::getModeBit($mapType, $difficulty);

        return $result;
    }

    /**
     * get difficulty data of the creatures listed by handleNpcLoot
     *
     * @param  CreatureList  $npc        creatures that can give the item
     * @param  ?CreatureList $parentObj  base versions of these creatures
     * @return array [id => [versions, difficulties]]
     */
    private function getShownNpcs(CreatureList $npc, ?CreatureList $parentObj) : array
    {
        $getInfo = fn(CreatureList $x) => array(
            [1 => (int)$x->getField('difficultyEntry1'), 2 => (int)$x->getField('difficultyEntry2'), 3 => (int)$x->getField('difficultyEntry3')],
            (int)$x->getField('maxLevel')
        );

        $base = [];
        if ($parentObj && !$parentObj->error)
            foreach ($parentObj->iterate() as $__)
                $base[$parentObj->id] = $getInfo($parentObj);

        $shown = $base;
        foreach ($npc->iterate() as $__)
            if (!isset($base[$npc->getField('parentId')]))
                $shown[$npc->id] ??= $getInfo($npc);

        $spawned = $this->getSpawnedDifficulties('::creature_spawns', array_keys($shown));
        foreach ($shown as $id => [$versions, $maxLevel])
            $shown[$id] = [$versions, $this->getNpcDifficulties($id, $versions, $maxLevel, $spawned)];

        return $shown;
    }

    /**
     * build loot part of a creature row: the highest chance, and the chance and stack size of each difficulty
     *
     * @param  int   $npcId         listed creature
     * @param  array $versions      [1 => id, 2 => id, 3 => id] difficulty versions; 0 if unused
     * @param  array $difficulties  [[mapType, difficulty], ..]
     * @param  array $lootIds       [creature id => loot id] creatures that can give the item
     * @param  array $result        [loot id => stack+chance-info]
     * @return array stack+chance-info with modes
     */
    private function buildNpcLoot(int $npcId, array $versions, array $difficulties, array $lootIds, array $result) : array
    {
        $modes = ['mode' => 0];
        $loot  = [];

        foreach ($difficulties as [$mapType, $difficulty])
        {
            $usedId = $this->getNpcVersion($npcId, $versions, $mapType, $difficulty);
            if (!isset($lootIds[$usedId]))
                continue;

            $row = $result[$lootIds[$usedId]];
            $bit = self::getModeBit($mapType, $difficulty);

            $modes['mode'] |= $bit;
            $modes[$bit]    = ['count' => $row['count'], 'outof' => 10000, 'stack' => $row['stack']];
            if (isset($row['pctstack']))
                $modes[$bit]['pctstack'] = $row['pctstack'];

            $loot[] = $row;
        }

        // no difficulty gives the item -> still list the creature
        if (!$loot)
            foreach ([$npcId, ...$versions] as $id)
                if (isset($lootIds[$id]))
                    $loot[] = $result[$lootIds[$id]];

        // same chance -> prefer the larger stack
        usort($loot, fn($a, $b) => [$b['percent'], $b['stack'][1], $b['stack'][0]] <=> [$a['percent'], $a['stack'][1], $a['stack'][0]]);

        return array_merge($loot[0], ['modes' => $modes]);
    }

    /**
     * fetch loot container for item provided to __construct
     *
     * @param  array $lootTableList [optional] limit lookup to provided loot template table names
     * @return bool  success
     */
    public function getByItem(array $lootTableList = []) : bool
    {
        if (!$this->entry)
            return false;

        $refResults = [];

        /*
            get references containing the item
        */
        $newRefs = DB::World()->selectAssoc(
            $this->queryTemplate,
            Loot::REFERENCE, Loot::REFERENCE,
            [['lt1.`item` = %i', $this->entry], ['lt1.`reference` = 0']]
        );

        /*
        i'm currently not seeing a reasonable way to blend this into creature/gobject/etc tabs as one entity may drop the same item multiple times, with and without conditions.
        if ($newRefs)
        {
            $cnd = new Conditions();
            if ($cnd->getBySource(Conditions::SRC_REFERENCE_LOOT_TEMPLATE, entry: $this->entry))
                if ($cnd->toListviewColumn($newRefs, $x, $this->entry))
                    $this->storejsGlobals($cnd->getJSGlobals());
        }
        */

        while ($newRefs)
        {
            $curRefs = $newRefs;
            $newRefs = DB::World()->selectAssoc(
                $this->queryTemplate,
                Loot::REFERENCE, Loot::REFERENCE,
                [['lt1.`reference` IN %in', array_unique(array_column($curRefs, 'entry'))]]
            );

            $refResults += $this->calcChance($curRefs, true);
        }

        /*
            search the real loot-templates for the itemId and gathered refs
        */
        foreach (self::TEMPLATES as $lootTemplate)
        {
            if ($lootTableList && !in_array($lootTemplate, $lootTableList))
                continue;

            if ($lootTemplate == Loot::REFERENCE)
                continue;

            $where = [[DB::OR, [[DB::AND, [['lt1.`reference` = 0'], ['lt1.`item` = %i', $this->entry]]]]]];
            if ($refResults)
                $where[0][1][] = ['lt1.`reference` IN %in', array_keys($refResults)];

            $result = $this->calcChance(DB::World()->selectAssoc(
                $this->queryTemplate,
                $lootTemplate, $lootTemplate,
                $where
            ));

            // do not skip here if $result is empty. Additional loot for spells and quest is added separately

            // format for actual use
            foreach ($result as $k => $v)
            {
                unset($result[$k]);
                $v['percent'] = round($v['percent'] * 100, 3);
                $result[abs($k)] = $v;
            }

            $ids = array_keys($result);

            // fill ListviewTabs
            match ($lootTemplate)
            {
                Loot::GAMEOBJECT  => $this->handleObjectLoot( $ids, $result),
                Loot::MAIL        => $this->handleMailLoot(   $ids, $result),
                Loot::SPELL       => $this->handleSpellLoot(  $ids, $result),
                Loot::CREATURE    => $this->handleNpcLoot(    $ids, $result, self::NPC_DROPPED,       'lootId'),
                Loot::PICKPOCKET  => $this->handleNpcLoot(    $ids, $result, self::NPC_PICKPOCKETED,  'pickpocketLootId'),
                Loot::SKINNING    => $this->handleNpcLoot(    $ids, $result, self::NPC_SKINNED,       'skinLootId'),    // tabId < 0: assigned real id later
                Loot::PROSPECTING => $this->handleGenericLoot($ids, $result, self::ITEM_PROSPECTED,   'id'),
                Loot::MILLING     => $this->handleGenericLoot($ids, $result, self::ITEM_MILLED,       'id'),
                Loot::ITEM        => $this->handleGenericLoot($ids, $result, self::ITEM_CONTAINED,    'id'),
                Loot::DISENCHANT  => $this->handleGenericLoot($ids, $result, self::ITEM_DISENCHANTED, 'disenchantId'),
                Loot::FISHING     => $this->handleGenericLoot($ids, $result, self::ZONE_FISHED,       'id')            // subAreas are currently ignored
            };
        }

        // finalize tabs
        foreach ($this->listviewTabs as $idx => [$type, $data, $name, $id, $extraCols, $hiddenCols, $visibleCols])
        {
            $tabData = array(
                'data' => $data,
                'name' => $name,
                'id'   => $id
            );

            // show difficulty buttons if any source has a difficulty
            if (in_array($type, [Type::NPC, Type::OBJECT]) && array_filter($data, fn($x) => $x['modes']['mode']))
            {
                $tabData['_totalCount']     = 10000;
                $tabData['computeDataFunc'] = '$Listview.funcBox.initLootTable';
                $tabData['onAfterCreate']   = '$Listview.funcBox.addModeIndicator';

                if ($type == Type::OBJECT)
                    $extraCols[] = '$Listview.extraCols.mode';
            }

            if ($extraCols)
                $tabData['extraCols'] = array_unique($extraCols);

            if ($hiddenCols)
                $tabData['hiddenCols'] = array_unique($hiddenCols);

            if ($visibleCols)
                $tabData['visibleCols'] = array_unique($visibleCols);

            $this->results[$idx] = [Type::getFileString($type), $tabData];
        }

        return true;
    }

    private function handleGenericLoot(array $ids, array $result, int $tabId, string $dbField) : bool
    {
        if (!$ids)
            return false;

        [$type, &$data, , , &$extraCols, ,] = $this->listviewTabs[$tabId];

        $srcObj = Type::newList($type, [[$dbField, $ids]]);
        if (!$srcObj || $srcObj->error)
            return false;

        $srcData = $srcObj->getListviewData();
        $this->storeJSGlobals($srcObj->getJSGlobals(GLOBALINFO_SELF | GLOBALINFO_RELATED));

        $extraCols[] = '$Listview.extraCols.percent';

        foreach ($srcObj->iterate() as $__)
            $data[] = array_merge($srcData[$srcObj->id], $result[$srcObj->getField($dbField)]);

        return true;
    }

    private function handleNpcLoot(array $ids, array $result, int $tabId, string $dbField) : bool
    {
        if (!$ids)
            return false;

        $npc = new CreatureList(array([$dbField, $ids]));
        if ($npc->error)
            return false;

        // difficulty versions are displayed as their base version
        // resolve them by creature id; loot ids are not guaranteed to match it and may be shared between creatures
        $parentIds = [];
        $lootIds   = [];
        foreach ($npc->iterate() as $__)
        {
            $lootIds[$npc->id] = $npc->getField($dbField);
            if ($p = $npc->getField('parentId'))
                $parentIds[$p] = $p;
        }

        if ($parentIds)
        {
            $parentObj = new CreatureList(array(['id', array_values($parentIds)]));
            if (!$parentObj->error)
            {
                $this->storeJSGlobals($parentObj->getJSGlobals());
                $parentData = $parentObj->getListviewData();
            }
        }

        $srcData = $npc->getListviewData();
        $this->storeJSGlobals($npc->getJSGlobals(GLOBALINFO_SELF | GLOBALINFO_RELATED));

        $shown  = $this->getShownNpcs($npc, $parentObj ?? null);
        $listed = [];
        foreach ($npc->iterate() as $__)
        {
            $shownId = isset($parentData[$npc->getField('parentId')]) ? $npc->getField('parentId') : $npc->id;

            // one row per creature; its difficulty versions are merged into it
            if (isset($listed[$shownId]))
                continue;

            $listed[$shownId] = true;

            if ($tabId == self::NPC_SKINNED)
                $tabRef = match(true)
                {
                    $npc->isMineable()    => self::NPC_MINED,
                    $npc->isGatherable()  => self::NPC_GATHERED,
                    $npc->isSalvageable() => self::NPC_SALVAGED,
                    default               => self::NPC_SKINNED
                };

            [, &$data, , , &$extraCols, ,] = $this->listviewTabs[$tabRef ?? $tabId];

            [$versions, $difficulties] = $shown[$shownId];

            $data[]      = array_merge($parentData[$shownId] ?? $srcData[$npc->id], $this->buildNpcLoot($shownId, $versions, $difficulties, $lootIds, $result));
            $extraCols[] = '$Listview.extraCols.percent';
        }

        return true;
    }

    private function handleSpellLoot(array $ids, array $result) : bool
    {
        $conditions = array(
            DB::OR,
            [DB::AND, ['effect1CreateItemId', $this->entry], [DB::OR, ['effect1Id', SpellList::EFFECTS_ITEM_CREATE], ['effect1AuraId', SpellList::AURAS_ITEM_CREATE]]],
            [DB::AND, ['effect2CreateItemId', $this->entry], [DB::OR, ['effect2Id', SpellList::EFFECTS_ITEM_CREATE], ['effect2AuraId', SpellList::AURAS_ITEM_CREATE]]],
            [DB::AND, ['effect3CreateItemId', $this->entry], [DB::OR, ['effect3Id', SpellList::EFFECTS_ITEM_CREATE], ['effect3AuraId', SpellList::AURAS_ITEM_CREATE]]]
        );
        if ($ids)
            $conditions[] = ['id', $ids];

        $srcObj = new SpellList($conditions);
        if ($srcObj->error)
            return false;

        $this->storeJSGlobals($srcObj->getJSGlobals(GLOBALINFO_SELF | GLOBALINFO_RELATED));
        [, &$data, , , &$extraCols, , &$visibleCols] = $this->listviewTabs[self::SPELL_CREATED];

        if (!empty($result))
            $extraCols[] = '$Listview.extraCols.percent';

        if ($srcObj->hasSetFields('reagent1', 'reagent2', 'reagent3', 'reagent4', 'reagent5', 'reagent6', 'reagent7', 'reagent8'))
            $visibleCols[] = 'reagents';

        foreach ($srcObj->getListviewData() as $id => $row)
            $data[] = array_merge($row, $result[$id] ?? ['percent' => -1]);

        return true;
    }

    private function handleMailLoot(array $ids, array $result) : bool
    {
        // quest part
        $conditions = array(DB::OR,
            ['rewardChoiceItemId1', $this->entry], ['rewardChoiceItemId2', $this->entry], ['rewardChoiceItemId3', $this->entry], ['rewardChoiceItemId4', $this->entry], ['rewardChoiceItemId5', $this->entry],
            ['rewardChoiceItemId6', $this->entry], ['rewardItemId1',       $this->entry], ['rewardItemId2',       $this->entry], ['rewardItemId3',       $this->entry], ['rewardItemId4',       $this->entry]
        );
        if ($ids)
            $conditions[] = ['rewardMailTemplateId', $ids];

        $quests = new QuestList($conditions);
        if (!$quests->error)
        {
            $this->storeJSGlobals($quests->getJSGlobals(GLOBALINFO_SELF | GLOBALINFO_REWARDS));
            [, &$qData, , , , , ] = $this->listviewTabs[self::QUEST_REWARD];

            foreach ($quests->getListviewData() as $id => $row)
                $qData[] = array_merge($row, $result[$id] ?? ['percent' => -1]);
        }

        // achievement part
        $conditions = array(['itemExtra', $this->entry]);
        if ($ar = DB::World()->selectCol('SELECT `ID` FROM achievement_reward WHERE %if', $ids, '`MailTemplateID` IN %in OR %end', $ids, '`ItemID` = %i', $this->entry))
            array_push($conditions, ['id', $ar], DB::OR);

        $achievements = new AchievementList($conditions);
        if (!$achievements->error)
        {
            $this->storeJSGlobals($achievements->getJSGlobals(GLOBALINFO_SELF | GLOBALINFO_REWARDS));
            [, &$aData, , , , &$hiddenCols, &$visibleCols] = $this->listviewTabs[self::ACHIEVEMENT_REWARD];

            foreach ($achievements->getListviewData() as $id => $row)
                $aData[] = array_merge($row, $result[$id] ?? ['percent' => -1]);

            $hiddenCols[]  = 'rewards';
            $visibleCols[] = 'category';
        }

        return !$quests->error || !$achievements->error;
    }

    private function handleObjectLoot(array $ids, array $result) : bool
    {
        if (!$ids)
            return false;

        $srcObj = new GameObjectList(array(['lootId', $ids]));
        if ($srcObj->error)
            return false;

        $srcData = $srcObj->getListviewData();
        $modes   = $this->getObjectModes(array_keys($srcData));

        foreach ($srcData as $id => $row)
        {
            $tabId = match($row['type'])
            {
                25      => self::OBJECT_FISHED,             // fishing node
                -3      => self::OBJECT_GATHERED,           // herb
                -4      => self::OBJECT_MINED,              // vein
                default => self::OBJECT_CONTAINED           // general chest loot
            };

            [, &$tabData, , , &$extraCols, , &$visibleCols] = $this->listviewTabs[$tabId];

            $loot          = $result[$srcObj->getEntry($id)['lootId']];
            $loot['modes'] = ['mode' => $modes[$id]];
            foreach ([1, 2, 8, 16, 32, 64] as $bit)
                if ($modes[$id] & $bit)
                    $loot['modes'][$bit] = ['count' => $loot['count'], 'outof' => 10000];

            $tabData[]   = array_merge($row, $loot);
            $extraCols[] = '$Listview.extraCols.percent';
            if ($tabId != 15)
                $visibleCols[] = 'skill';
        }

        return true;
    }
}

?>
