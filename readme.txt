=== ImageMagick Engine ===
Contributors: rickardw, orangelab
Tags: image, picture, imagemagick, gd, regenerate
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.2.0
License: GPLv2 or later

Improve the quality of re-sized images by replacing standard GD library with ImageMagick.

== Description ==

Dramatically improve the quality of re-sized images by making WordPress use ImageMagick instead of standard GD image library.

Features

* Preserve embedded color profile in re-sized image
* Automatically recognize custom image sizes
* Allow regeneration of existing images (optionally for selected image sizes only)
* Configure image quality or use dynamically computed default value
* Optimize different image sizes for either quality or size

Languages: English, French, German, Swedish, Turkish

Requires either ImageMagick binary or Imagick PHP module.

== Installation ==

1. Install either ImageMagick or the Imagick PHP module (see FAQ for more information).
2. Download and extract plugin files to a folder in your wp-content/plugin directory.
3. Activate the plugin through the WordPress admin interface.
4. Configure ImageMagick settings and enable it on plugin settings page.
5. Regenerate existing images to take advantage of the new features.

If you have any questions or problems please make write in the support forum.

== Frequently Asked Questions ==

= What difference does it make? =

ImageMagick can result in huge improvements in the quality of re-sized images.

Take a look at the supplied screenshot, or try it yourself.

Note that the new images tend to be slightly larger than those of the standard GD library, especially if you specify a very high image quality (95+).

= How do I know if I have ImageMagick installed? =

If you have the PHP module installed the plugin will find it. You can check yourself using the phpinfo() function. We also automatically check a common location for the ImageMagick executable.

If you have shell access to a Linux/UNIX server you can use "which convert" to look for the ImageMagick executable.

= How do I install ImageMagick? =

You'll need full access to your server and a bit of technical know-how. If you do not have access you'll have to ask the server administrator.

Don't do it yourself unless you know what you are doing.

Most Linux distributions have a package for "ImageMagick". Some have a package for "php5-imagick". It is possible to install the PHP module using PEAR.

You can also find binary releases at http://www.imagemagick.org including a Windows installer.

= Can resized images be saved as WebP or AVIF? =

Yes. The plugin follows WordPress' `image_editor_output_format` filter, the same setting core uses for the sizes it creates itself. Plugins such as Modern Image Formats use it, and you can add it yourself:

`add_filter( 'image_editor_output_format', function ( $formats ) {
    $formats['image/jpeg'] = 'image/webp';
    return $formats;
} );`

If the selected engine cannot write the requested format, the size is saved in the format of the original image. The image quality setting applies to JPEG, WebP and AVIF files.

= Can I add my own ImageMagick operations? =

Yes, with a few lines of code. For the command-line engines, the `ime_cli_args` filter receives the options passed between the input and output file:

`add_filter( 'ime_cli_args', function ( $args, $context ) {
    return array_merge( $args, [ '-sharpen', '0x1' ] );
}, 10, 2 );`

For the Imagick and Gmagick engines, the `ime_before_write_image` action receives the image object right before it is saved:

`add_action( 'ime_before_write_image', function ( $image, $context ) {
    $image->sharpenImage( 0, 1 );
}, 10, 2 );`

`$context` holds `engine`, `source`, `destination`, `width`, `height`, `crop` and `resize_mode` (`quality` or `size`, as chosen for that image size on the settings page). Each argument must be its own array entry; the arguments are never passed through a shell.

== Screenshots ==

1. Settings: choose an image engine, see which ones your server actually has, and set how each image size is generated.
2. Regenerating existing images in adaptive batches, with progress, a time estimate and a cancel button.

== Changelog ==

= 2.2.1 =
* Fixed sizes set to "Optimize for quality" keeping all metadata of the original, including GPS location and the embedded Exif preview, which added about 30 KB to every resized camera photo. Metadata is now removed in both modes, and only "Preserve Exif data" decides whether Exif survives. Existing sizes keep their metadata until they are regenerated
* Resized images now always keep the original's colour profile, so colours no longer shift when metadata is removed
* With "Preserve Exif data" enabled, resized images no longer carry the original's embedded Exif preview, which is often 5 to 40 KB per file. GPS and the rest of the Exif data are kept

= 2.2.0 =
* Resized images now follow WordPress' `image_editor_output_format` setting, so a site that saves sizes as WebP or AVIF gets that format for the sizes ImageMagick Engine creates too. With Modern Image Formats set to generate only WebP or AVIF, those sizes are no longer saved as JPEG. Sizes fall back to the original format when the engine cannot write the requested one
* The image quality setting now also applies to WebP and AVIF files
* Added the `ime_cli_args` filter and the `ime_before_write_image` action for adding your own ImageMagick operations to a resize

= 2.1.1 =
* Fixed the Gmagick engine failing on every resize with current versions of the Gmagick PHP extension
* Fixed the Gmagick engine mirroring photos with Exif orientation 5 or 7 the wrong way, and photos that keep their Exif data no longer show up rotated twice
* Fixed resizes with the Imagick engine failing when "Preserve Exif data" was enabled for sizes optimized for size

= 2.1.0 =
* Fixed regeneration removing the WebP/AVIF versions created by the Modern Image Formats plugin. They are now recreated for every regenerated size. Images that already lost them get them back when regenerated with "Also regenerate images already handled by ImageMagick Engine" checked
* Added a WP-CLI command: `wp ime regenerate`, with optional attachment IDs, `--sizes`, `--force` and `--dry-run`
* The settings page now explains why a command-line engine is unavailable, for example a wrong path, open_basedir, missing permissions, disabled proc_open, or a binary that fails to run
* Fixed valid ImageMagick and GraphicsMagick installs being rejected on servers where the `which` command is unavailable to PHP
* Fixed failed command-line resizes being reported as successful when an older version of the file already existed
* Fixed the path field being unreachable for an unavailable command-line engine, and saving an empty path storing the wrong directory, which stopped auto-detection

= 2.0.0 =
* Rebuilt the settings page: tabbed layout, engine status cards, and native WordPress form controls, buttons and progress bar that follow your admin colour scheme
* Image regeneration now runs in adaptive batches, survives a page reload, and can be cancelled and resumed
* Regeneration reports which images failed instead of stopping at a browser alert
* Removed jQuery and jQuery UI from the admin page
* Fixed the media page regenerate button submitting image sizes that were set to None
* Fixed the plugin preventing WordPress from creating modern format (WebP/AVIF) versions of the image sizes it handles, for example with the Modern Image Formats plugin. Those versions are still created by WordPress itself, not by the engine or quality settings in this plugin
* Image sizes created by this plugin now record their mime type and file size, the same information WordPress records, so other plugins can read it
* Added a notice on the settings page when JavaScript is disabled
* Requires WordPress 6.4 or later

= 1.9.0 =
* Tested compability with WordPress 7.0 and 7.1
* Add option to keep generating all image sizes with ImageMagick on WordPress 7.1, which otherwise creates some sizes in the browser
* Fix wrong size and wrong stored dimensions for images with an Exif orientation tag (rotated photos came out too small, or stretched when using the ImageMagick/GraphicsMagick binary)
* Fix resized images having wrong orientation when Exif orientation tag is set
* Add option to preserve Exif metadata (including GPS) when optimizing for size
* Add GraphicsMagick as an alternative to ImageMagick

= 1.8.0 =
* Security fixes: output escaping, input sanitization, removed inline JS event handlers
* Replace shell exec with proc_open to prevent shell injection without requiring escapeshellcmd
* Fix translations not loading
* Fix double-escaping bug in CLI path validation
* Fix duplicate option key bug in default settings
* Detect open_basedir restrictions when testing CLI path
* Clean up plugin data on uninstall
* Remove outdated WordPress 3.5 compatibility code

= 1.7.14 =
* Fix how translations was loaded again

= 1.7.13 =
* Fix how translations was loaded

= 1.7.12 =
* Security fix

= 1.7.9 =
* Add better support for ImageMagick 7.0

= 1.7.8 =
* Bugfix

= 1.7.7 =
* Prevent remote code execution vulnerabilities
* Fix fatal error when "exec" is not allowed by server

= 1.7.6 =
* Fix plugin vulnerabilities and added nonce checks

= 1.7.4 =
* Important bugfix

= 1.7.3 =
* Improve check that image file exists on server
* Fix check of executable path
* Tested compability with WordPress 6.0

= 1.7.2 =
* Fixed bug when no image editor available

= 1.7.1 =
* Use WP_Image_Editor class to generate filename
* Tested compability with WordPress 5.8.1

= 1.7.0 =
* Add option to resize images interlaced
* Fix: Don't attempt to regenerate SVG's.
* Handle scaled images with wp_get_original_image_path
* Bugfix cli executable respnsonse
* Tested compability with WordPress 5.8

= 1.6.5 =
* Turkish translation thanks to Haydar ŞAHİN
* Bugfix
* Tested compability with WordPress 5.5

= 1.6.4 =
* Critical bugfix for .jpeg files

= 1.6.3 =
* Clean up code and constant for version (thanks @paulschreiber)
* Disable warning for is_executable if open_basedir active

= 1.6.2 =
* Added medium_large image size by default
* Display version of ImageMagick CLI (thanks @marcissimus)

= 1.6.1 =
* Fixed deprecated use of gd_edit_image_support (thanks @chesio)

= 1.6.0 =
* Small bug fixes
* Small updates to admin UI

= 1.5.4 =
* Fixed a bug that could cause transparency errors with PNG

= 1.5.3 =
* Tested with WP 5.0

= 1.5.2 =
* Tested with WP 4.1

= 1.5.1 =
* Tested with WP 3.6
* Fix CSS problems with other users of jQuery dialogs

= 1.5.0 =
* Tested with WP 3.5-beta2
* Allow choosing between optimize for quality & size for each image size
* Fix resize UI bug in media pop-up and new attachment editor (post.php)
* Add "ime_after_resize" action after resize
* Catch Imagick exceptions
* Modified code now uses more of WP standard coding style
* Updated French translation, thanks to Damien Fabreguettes
* Updated Swedish translation for new strings

= 1.4.0 =
* Tested with WP 3.3.1
* Resize / Force resize button in media library
* Add more precision to resize % when large nr of images
* More sanity tests in ajax resize code
* Use WordPress version of jQuery UI progressbar if available
* Split plugin init into early and late part
* Fix PHP notice (in initial plugin configuration)
* Updated swedish translation for new strings
* French translation thanks to Damien Fabreguettes

= 1.3.1 =
* Tested with WP 3.2.1
* Bugfix: escape '^' character on Windows (thanks to alx359)
* clean up IM command line argument handling a bit

= 1.3.0 =
* Tested agains WP 3.2
* Fix JS to be compatible with jQuery 1.6
* Remove some PHP notices
* Change command line limit values to specifik byte amounts (instead of "mb") for compatability with really old IM versions
* Handle open_basename restrictions better
* Handle older versions (pre 6.3.1) of PHP Imagick class
* IM and WordPress compute aspect ratio slightly differently, force the WP values

= 1.2.3 =
* Fix bug in resize all images handling, also remove some PHP notices. Thanks to Andreas Kleinschmidt for the report
* Upgrade jQuery UI Progressbar to version 1.8.9, to match version of UI Core in WordPress

= 1.2.2 =
* Fixed filepath with spaces on Windows
* Tested with WordPress 3.1.2
* Added question to FAQ

= 1.2.1 =
* Fix deprecated warning
* Tested with WordPress 3.1

= 1.2.0 =
* Rewrite image cropping for Imagick PHP module to make sure we keep image profiles. Thanks to Christian Münch for report
* Improve test for IM executable
* Administration: AJAXify image resizing, clarify engine selection, only load css/js on actual plugin page
* Handle progressbar version incompatability for jQuery UI 1.8 (in WP 3.1) and jQuery UI 1.7 (in WP 3.0)
* Tested with WordPress 3.1-RC2

= 1.1.2 =
* Fix bug with forced resize of custom image sizes
* Fix warning with open_basedir restriction during path test
* German translation

= 1.1.1 =
* Fix search-and-replace error from 1.1 that made it impossible to change settings! Thanks to Marco M. Jaeger for report!

= 1.1 =
* Working localization
* Added Swedish translation

= 1.0 =
* Initial release

== Upgrade Notice ==

= 1.2.0 =
Fixes plugin jQuery UI script incompatibility for WordPress 3.1

== Contribute ==

Code repo available on https://github.com/orangelabweb/imagemagick-engine/
