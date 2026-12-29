![logo](../static/images/logos/home.png)

[🇬🇧 Ingles](README.md) | [🇪🇸 Español](README_ES.md)

## Introducción

- AoWoW es una herramienta de base de datos para World of Warcraft v3.3.5 (compilación 12340)
- Se basa en la otra famosa herramienta de base de datos de WoW, featuring the red smiling rocket.
- Si bien los primeros lanzamientos se pueden encontrar ya en 2008, hoy es imposible decir quién creó este proyecto.
- Esta es una reescritura completa del código PHP del lado del servidor y una actualización de los javascripts del lado del cliente desde 2008 a algo del 2013.
- Yo mismo no me atribuyo ningún crédito por las secuencias de comandos, el diseño y la disposición del lado del cliente que estos scripts php atienden.
- Además, ¡este proyecto no está destinado a ser utilizado con fines comerciales de ningún tipo!

## Requisitos

+ Servidor web que ejecuta PHP ≥ 8.4, incluidas las extensiones:
  + SimpleXML
  + GD
  + Mysqli
  + mbString
  + fileinfo
  + intl
  + GMP (para iniciar sesión con cuentas de AzerothCore)
+ MySQL ≥ 5.7.0 o MariaDB ≥ 10.6.4
+ [Composer](https://getcomposer.org/download/)
+ Las herramientas requieren cmake: consulte los repositorios individuales para obtener información detallada
  + [MPQExtractor](https://github.com/Sarjuuk/MPQExtractor) / [FFmpeg](https://ffmpeg.org/download.html) / [BLPConverter](https://github.com/Sarjuuk/BLPConverter) (opcional)
  + A los usuarios de Windows les puede resultar más fácil utilizar estas alternativas
     + [MPQEditor](http://www.zezula.net/en/mpq/download.html) / [FFmpeg](http://ffmpeg.zeranoe.com/builds/) / [BLPConverter](https://github.com/PatrickCyr/BLPConverter) (opcional)

El procesamiento de audio puede requerir [lame](https://sourceforge.net/projects/lame/files/lame/3.99/) o [vorbis-tools](https://www.xiph.org/downloads/) (que puede requerir libvorbis (que puede requerir libogg))

En Linux (basado en Debian) puede instalar los requisitos con el siguiente comando:

```
sudo apt install php-gd php-xml php-mbstring php-mysql php-intl php-gmp composer -y
```

#### Altamente recomendada

+ Establecer los siguientes valores de configuración en su servidor AzerothCore aumentará en gran medida la precisión de los puntos de generación
  > Calculate.Creature.Zone.Area.Data = 1
  > Calculate.Gameoject.Zone.Area.Data = 1

## Instalación

#### 1. Adquirir los repositorios requeridos

- `git clone https://github.com/azerothcore/aowow.git aowow`
- `git clone https://github.com/Sarjuuk/MPQExtractor.git MPQExtractor`
- ejecute `composer install` dentro del directorio de aowow

#### 2. Preparar la base de datos

Asegúrese de que la cuenta que va a utilizar tenga acceso **completo** a la base de datos que AoWoW va a ocupar e idealmente solo acceso de **lectura** a la base de datos mundial a la que va a hacer referencia. Importe en orden los archivos 01 - 03 de `setup/sql/` a la base de datos de AoWoW, por ejemplo `mysql --default-character-set=utf8mb4 -p {your-db-here} < setup/sql/01-db_structure.sql`. Los cambios de `setup/sql/updates/` se aplican con `php aowow --update` (también forma parte de `php aowow --setup`).

AoWoW no crea ni modifica ninguna tabla en las bases de datos de AzerothCore.

Para generar toda la base de datos de AoWoW a partir de una base de datos de AzerothCore (como hace el workflow de releases), ejecute `bash setup/generate-db.sh`. Por defecto usa [acore-docker](https://github.com/azerothcore/acore-docker) en `127.0.0.1:63306`; los ajustes que se pueden cambiar están al principio del script.

#### 3. Archivos creados en el servidor

Asegúrese de que el servidor web pueda escribir los siguientes directorios y sus hijos. Si faltan, la configuración los creará con los permisos adecuados.

 * `cache/`
 * `config/`
 * `static/download/`
 * `static/widgets/`
 * `static/js/`
 * `static/uploads/`
 * `static/images/wow/`
 * `datasets/`
 
#### 4. Extraiga los archivos del cliente (MPQ)

Extraiga los siguientes directorios de los archivos del cliente a `setup/mpqdata/`, mientras mantiene el orden de los parches (base mpq -> patch-mpq: 1 -> 9 -> A -> Z). Las rutas requeridas se encuentran dispersas por los archivos. Sobrescriba los archivos más antiguos si se le solicita.

   .. Para cada configuración regional que vayas a utilizar:
   > \<localeCode>/DBFilesClient/
   > \<localeCode>/Interface/WorldMap/
   > \<localeCode>/Interface/FrameXML/GlobalStrings.lua

   .. Una vez es suficiente (aunque aún aplica el código local):
   > \<localeCode>/Interface/TalentFrame/
   > \<localeCode>/Interface/Glues/Credits/
   > \<localeCode>/Interface/Icons/
   > \<localeCode>/Interface/Spellbook/
   > \<localeCode>/Interface/PaperDoll/
   > \<localeCode>/Interface/GLUES/CHARACTERCREATE/
   > \<localeCode>/Interface/Pictures
   > \<localeCode>/Interface/PvPRankBadges
   > \<localeCode>/Interface/FlavorImages
   > \<localeCode>/Interface/Calendar/Holidays/
   > \<localeCode>/Sound/

   .. Opcionalmente (no usado en AoWoW):
   > \<localeCode>/Interface/GLUES/LOADINGSCREENS/

**PRESTE ATENCIÓN:** debe crear un directorio en `setup/mpqdata/` como `enus` (MINÚSCULAS) que contenga los datos enumerados anteriormente.

Por ejemplo, puede simplemente copiar el directorio `Interface` y `DBFilesClient` en `setup/mpqdata/enus/` y mover `Sound` a `setup/mpqdata/enus`.

Puede usar MPQ Extractor para extraer los datos; una vez que lo haya instalado correctamente, puede usar este script bash para extraer los datos en el orden correcto.

- [extract.sh](https://gist.github.com/Helias/d9bd7708e28e9e8dcd5274bd2f3b68bc)

#### 5. Vuelva a codificar los archivos de audio.

Los archivos WAV deben volver a codificarse como `ogg/vorbis` y algunos MP3 pueden identificarse como `application/octet-stream` en lugar de `audio/mpeg`.

 * [Ejemplo para Windows](https://gist.github.com/Sarjuuk/d77b203f7b71d191509afddabad5fc9f)
 * [Ejemplo para \*nix](https://gist.github.com/Sarjuuk/1f05ef2affe49a7e7ca0fad7b01c081d)

Nota: llevará mucho tiempo.

#### 6. Ejecute la configuración inicial desde la CLI

`php aowow --setup`

Esto debería guiarlo con una participación mínima requerida por su parte, pero llevará algo de tiempo, especialmente compilar las imágenes de zona. Úselo para familiarizarse con las otras funciones que tiene esta configuración. Sí, lo digo en serio: *¡Ve a leer el código!* Te ayudará a comprender cómo configurar AoWoW y mantenerlo sincronizado con tu base de datos mundial.

Cuando haya creado su cuenta de administrador, habrá terminado.

#### 7. Opcional: visor de modelos 3D

Las páginas de PNJ, entidades, objetos y hechizos pueden mostrar su modelo en 3D debajo de Notas rápidas, dibujado en el navegador con WebGL a partir de archivos convertidos desde los datos de su propio cliente. Los visitantes pueden ocultarlo, y "Ver en 3D" abre una vista más grande. Está desactivado por defecto y no hace peticiones a otros sitios.

1. Ejecute `php aowow --update` si su instalación es anterior al visor; añade las opciones `modelviewer_3d` y `modelviewer_url`.
2. Extraiga también estos directorios de los archivos del cliente en `setup/mpqdata/` (o `setup/mpqdata/<localeCode>/`): `Creature/`, `Character/`, `World/`, `Item/ObjectComponents/`, `Item/TextureComponents/` y `Textures/BakedNpcTextures/`.
3. Ejecute `php aowow --build=modelviewer`. Convierte los modelos a `static/modelviewer/models/` y sus texturas a `static/modelviewer/textures2/` y tarda un rato, durante el cual el sitio está en modo de mantenimiento. Añada `--force` para convertirlos de nuevo.
4. Ponga `modelviewer_3d` a `1` con `php aowow --siteconfig`.

Las páginas que ya están en caché mantienen su estado anterior hasta que la caché caduca, así que vacíe `cache/template/` (o memcached) después de cambiar `modelviewer_3d` o de volver a ejecutar la conversión.

Para servir los archivos de modelos desde otro servidor que usted controle, copie allí ambos directorios y ponga en `modelviewer_url` su URL base (el directorio que contiene `models/` y `textures2/`). Ese servidor debe permitir peticiones de origen cruzado desde su sitio AoWoW (cabecera CORS `Access-Control-Allow-Origin`). AoWoW no puede comprobar de antemano si ese servidor tiene un modelo, así que con `modelviewer_url` definido "Ver en 3D" sigue activo en las páginas sin modelo convertido (anillos, abalorios, entidades WMO) y muestra que no hay modelo disponible. Si `modelviewer_url` está vacío, los archivos se sirven desde `static/modelviewer/` bajo `STATIC_URL`, que necesita la misma cabecera si está en otro servidor.

Los modelos se muestran en su pose de reposo, sin animaciones. Los PNJ humanoides se muestran sin su equipo, y las entidades que son WMO (edificios grandes, barcos) no tienen vista 3D. Las armas, escudos, cascos y hombreras se muestran solos (los cascos usan el modelo de humano varón). El resto de la armadura se muestra puesta en un personaje, con un selector de raza y sexo que empieza con un humano varón.

En lugar de convertir los archivos del cliente, el visor puede cargar los modelos desde un servidor ZamModelViewer externo, el mismo enfoque que usa [Keira3](https://github.com/azerothcore/Keira3). Ponga `modelviewer_source` a `1`, `modelviewer_ext_script_url` a la URL del `viewer.min.js` del servidor y `modelviewer_ext_data_url` a su ruta de contenido. Ambas URL están vacías por defecto, y mientras alguna esté vacía se usan los archivos locales. Las páginas cargan entonces el script ZamModelViewer de Wowhead desde ese servidor, y el script también carga su hoja de estilos desde `wow.zamimg.com`. Estos servidores suelen tener datos de la versión actual (retail), así que cuando no tiene modelo para el ID de visualización 3.3.5 de un objeto, se usa en su lugar el ID de visualización retail del objeto de la tabla `aowow_items_retail_display` (que rellenan las actualizaciones SQL). Con esta fuente no hace falta extraer archivos del cliente, los modelos reproducen su animación de reposo, un desplegable de animación bajo el modelo cambia a cualquier otra animación que tenga el modelo, y las armas, cascos y hombreras también se pueden mostrar en un personaje.

## Solución de problemas

**P: La página aparece blanca, sin ningún estilo.**

- R: El contenido estático no se muestra. O estás utilizando SSL y AoWoW no puede detectarlo o STATIC_HOST no está definido correctamente. De cualquier manera, esto se puede solucionar mediante la configuración `php aowow --siteconfig`
- Probablemente necesites modificar [13] y [18].
- Por ejemplo, si tu proyecto está en `htdocs/aowow/` (o `/var/www/html/aowow`), de ahí que lo visitas con `http://localhost/aowow/`, debes poner:

- [10] localhost/aowow
- [15] localhost/aowow/static

**P: Error grave: No se puede heredar la función abstracta \<nombreFunción> (abstracta previamente declarada en \<nombreClase>) en \<ruta>**

- R: Estás utilizando módulos de optimización de caché para PHP, que están en conflicto entre sí. (Zend OPcache, Cache, ..) Deshabilite todos menos uno.

**P: Algunas imágenes generadas aparecen distorsionadas o tienen problemas con el canal alfa.**

- R: La compresión de imágenes está más allá de mi comprensión, por lo que no puedo solucionar estos problemas dentro de blpReader.
- PERO puede convertir el archivo blp afectado en un archivo png en el mismo directorio, utilizando el BLPConverter proporcionado.
- AoWoW dará prioridad a los archivos png sobre los archivos blp.

**P: ¿Cómo puedo hacer que funcione el visor de modelos?**

- R: Ya no puedes. Wowhead cambió de Flash a WebGL (como debería) y movió o eliminó los archivos antiguos en el proceso.

**P: ¡Recibo errores aleatorios de JavaScript!**

- R: Algunas configuraciones de servidor o servicios externos (como Cloudflare) vienen con módulos que minimizan automáticamente los archivos js y css. A veces se rompen en el proceso. Deshabilite el módulo en este caso.

**P: Algunos resultados de búsqueda dentro del generador de perfiles actúan de forma bastante extraña. ¿Como funciona?**

- R: Cada vez que intentas ver un personaje nuevo, AoWoW debe buscarlo primero. Dado que los datos están estructurados para las necesidades de TrinityCore y no para una fácil visualización, AoWoW necesita guardarlos y reestructurarlos localmente. Con este fin, cada solicitud de carácter se coloca en una cola. Si bien la cola no está vacía, se ejecuta una única instancia de `prQueue` en segundo plano para no abrumar la base de datos de caracteres con solicitudes. Esto también significa que algunas consultas de búsqueda más exóticas no se pueden ejecutar en la base de datos de personajes y tienen que usar los perfiles almacenados en caché incompletos/obsoletos de AoWoW.

**P: La carga de la captura de pantalla falla porque el tamaño del archivo es demasiado grande y/o los subdirectorios son visibles desde la web.**

- R: Ese es un problema de configuración del servidor web. Si está utilizando Apache, es posible que necesite [habilitar el uso de .htaccess] (http://httpd.apache.org/docs/2.4/de/mod/core.html#allowoverride). Otros servidores requieren una configuración individual.

**P: Un artículo, misión o NPC que agregué o edité no se puede buscar. ¿Por qué?**

- R: Sólo se realiza una búsqueda en la configuración regional utilizada actualmente. Es posible que solo haya editado el campo de nombre en la tabla base en lugar de agregar varias cadenas en las tablas \*_locale apropiadas. En este caso, las búsquedas en una configuración regional distinta del inglés se ejecutan en un campo de nombre vacío._

**P: No se pudo conectar a la base de datos.**

- R: verifique la configuración de su archivo en `aowow/config/config.php`, si todo está correcto, verifique si su contraseña tiene el carácter **"#"** contenido en la contraseña y reemplácelo con el carácter *codificado (URL)* corresponsal **"%23"**, haga lo mismo con los caracteres especiales si aún recibe este error.
- Si no lo resuelve, intente no utilizar **"#"** en su contraseña.

**P: No puedo ver Datos breves. Error de consola "Markup.js" no encontrado**

R: Desafortunadamente, a veces la configuración puede fallar al copiar `tools/filegen/templates/Markup.js.in` en `static/js/Markup.js` por motivos de permisos, ya que esto también puede faltar en otros archivos js, verifique el problema de permisos o copiarlos manualmente.

## Gracias

- @mix: por proporcionar el script php para analizar .blp y .dbc en imágenes y tablas utilizables.
- @LordJZ: la clase contenedora para DBSimple; la idea básica para la clase de usuario.
- @kliver: Implementación básica de carga de capturas de pantalla.
- @Sarjuuk: mantener del proyecto.

## Gracias especiales

Said website with the red smiling rocket, for providing this beautifull website!

Por favor, no considere este proyecto como una estafa descarada, sino como "Nos gustó mucho su presentación, pero a medida que avanza el tiempo y el contenido, lamentablemente ya no nos proporciona los datos que necesitamos".

![Usa insignias](http://forthebadge.com/images/badges/uses-badges.svg)
