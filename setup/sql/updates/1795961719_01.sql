DELETE FROM `aowow_config` WHERE `key` IN ('modelviewer_source', 'modelviewer_ext_script_url', 'modelviewer_ext_data_url');
INSERT INTO `aowow_config` VALUES
    ('modelviewer_source',         '0', '0', 1, 145, 'where the 3D viewer gets its models (requires MODELVIEWER_3D) - 0:local files built with php aowow --build=modelviewer, 1:external ZamModelViewer host'),
    ('modelviewer_ext_script_url', 'https://wowgaming.altervista.org/modelviewer/scripts/viewer.min.js', 'https://wowgaming.altervista.org/modelviewer/scripts/viewer.min.js', 1, 136, 'external source: URL of the ZamModelViewer script (viewer.min.js)'),
    ('modelviewer_ext_data_url',   'https://wowgaming.altervista.org/modelviewer/data/get.php?path=', 'https://wowgaming.altervista.org/modelviewer/data/get.php?path=', 1, 136, 'external source: content path the viewer prefixes to meta/, mo3/ and textures/ file names');
