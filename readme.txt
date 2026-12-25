=== WPML Post & CPT Cloner ===
Contributors: custom
Tags: clone, duplicate, custom post type, WPML, translations
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later

Clone a post or custom post type item, optionally clone its WPML translation group, preserve the language association, and choose a different destination post type.

== Installation ==
1. Upload the ZIP through Plugins > Add New > Upload Plugin.
2. Activate the plugin.
3. Edit a post or CPT item.
4. Use the “Clone post / change post type” panel.
5. Choose the destination post type and whether to clone linked WPML translations.
6. Click “Clone now”. Copies are created as drafts.

== Notes ==
- Designed for WPML. Without WPML, it clones only the current item.
- Copies title, content, excerpt, selected post properties, post meta, compatible taxonomy terms, and featured image.
- Translation copies are assigned to a new WPML translation group; originals are not changed.
- The destination post type is applied to every cloned language in the selected translation group.
- Review custom fields and plugin-specific metadata after cloning. Some plugins store post-type-specific IDs or serialized references that require their own migration logic.
- This initial version does not clone attachments as separate media items; the featured image is referenced from the original media library.
