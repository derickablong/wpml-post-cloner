<?php
/**
 * Plugin Name: WPML Post & CPT Cloner
 * Description: Clone posts and custom post types, optionally cloning their WPML translations as a linked EN/FR group, with support for changing the destination post type.
 * Version: 1.0.0
 * Author: Custom
 * License: GPL-2.0-or-later
 * Text Domain: wpml-post-cpt-cloner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WPML_Post_CPT_Cloner {
	const NONCE_ACTION = 'wpcpc_clone_post';
	const META_KEY     = '_wpcpc_cloned_from';

	public function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'admin_post_wpcpc_clone', array( $this, 'handle_clone' ) );
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
	}

	public function add_meta_box() {
		$post_types = get_post_types( array( 'show_ui' => true ), 'names' );
		unset( $post_types['attachment'], $post_types['wp_block'], $post_types['wp_template'], $post_types['wp_template_part'], $post_types['wp_navigation'] );

		foreach ( $post_types as $post_type ) {
			add_meta_box(
				'wpcpc-clone-box',
				__( 'Clone post / change post type', 'wpml-post-cpt-cloner' ),
				array( $this, 'render_meta_box' ),
				$post_type,
				'side',
				'high'
			);
		}
	}

	public function render_meta_box( $post ) {
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			echo '<p>' . esc_html__( 'You do not have permission to clone this item.', 'wpml-post-cpt-cloner' ) . '</p>';
			return;
		}

		$post_types = get_post_types( array( 'show_ui' => true ), 'objects' );
		unset( $post_types['attachment'], $post_types['wp_block'], $post_types['wp_template'], $post_types['wp_template_part'], $post_types['wp_navigation'] );

		wp_nonce_field( self::NONCE_ACTION . '_' . $post->ID, 'wpcpc_nonce' );

		echo '<p>' . esc_html__( 'Create a copy and optionally place it in another post type.', 'wpml-post-cpt-cloner' ) . '</p>';
		echo '<p><label for="wpcpc_target_type"><strong>' . esc_html__( 'Destination post type', 'wpml-post-cpt-cloner' ) . '</strong></label></p>';
		echo '<select name="wpcpc_target_type" id="wpcpc_target_type" style="width:100%;">';
		foreach ( $post_types as $type ) {
			if ( ! post_type_supports( $type->name, 'editor' ) && ! post_type_supports( $type->name, 'title' ) ) {
				continue;
			}
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $type->name ),
				selected( $post->post_type, $type->name, false ),
				esc_html( $type->labels->singular_name )
			);
		}
		echo '</select>';

		if ( defined( 'ICL_SITEPRESS_VERSION' ) || has_filter( 'wpml_element_trid' ) ) {
			echo '<p style="margin-top:12px;"><label><input type="checkbox" name="wpcpc_clone_translations" value="1" checked> ';
			echo esc_html__( 'Clone linked translations and preserve their WPML association', 'wpml-post-cpt-cloner' );
			echo '</label></p>';
		} else {
			echo '<p class="description">' . esc_html__( 'WPML was not detected. Only this item will be cloned.', 'wpml-post-cpt-cloner' ) . '</p>';
		}

		echo '<p><button type="submit" form="wpcpc-clone-form" class="button button-primary" style="width:100%;">' . esc_html__( 'Clone now', 'wpml-post-cpt-cloner' ) . '</button></p>';
		echo '<form id="wpcpc-clone-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="wpcpc_clone">';
		echo '<input type="hidden" name="source_id" value="' . esc_attr( $post->ID ) . '">';
		echo '<input type="hidden" name="wpcpc_target_type" value="" id="wpcpc_target_type_hidden">';
		echo '<input type="hidden" name="wpcpc_clone_translations" value="0" id="wpcpc_clone_translations_hidden">';
		echo '<input type="hidden" name="wpcpc_nonce" value="' . esc_attr( wp_create_nonce( self::NONCE_ACTION . '_' . $post->ID ) ) . '">';
		echo '</form>';
		echo '<script>
		(function(){
			var box = document.getElementById("wpcpc-clone-box");
			if (!box) return;
			var button = box.querySelector("button[form=\'wpcpc-clone-form\']");
			var select = box.querySelector("#wpcpc_target_type");
			var checkbox = box.querySelector("input[name=\'wpcpc_clone_translations\'][type=\'checkbox\']");
			var hiddenType = box.querySelector("#wpcpc_target_type_hidden");
			var hiddenTranslations = box.querySelector("#wpcpc_clone_translations_hidden");
			if (button) button.addEventListener("click", function(e){
				hiddenType.value = select ? select.value : "";
				hiddenTranslations.value = checkbox && checkbox.checked ? "1" : "0";
			});
		})();
		</script>';
	}

	public function handle_clone() {
		$source_id = isset( $_POST['source_id'] ) ? absint( $_POST['source_id'] ) : 0;
		$source    = get_post( $source_id );

		if ( ! $source || ! current_user_can( 'edit_post', $source_id ) || ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You are not allowed to clone this item.', 'wpml-post-cpt-cloner' ), 403 );
		}

		check_admin_referer( self::NONCE_ACTION . '_' . $source_id, 'wpcpc_nonce' );

		$target_type = isset( $_POST['wpcpc_target_type'] ) ? sanitize_key( wp_unslash( $_POST['wpcpc_target_type'] ) ) : $source->post_type;
		if ( ! post_type_exists( $target_type ) || ! is_post_type_viewable( $target_type ) ) {
			$target_type = $source->post_type;
		}
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You are not allowed to create posts.', 'wpml-post-cpt-cloner' ), 403 );
		}

		$clone_translations = ! empty( $_POST['wpcpc_clone_translations'] ) && $this->wpml_available();
		$source_ids = $clone_translations ? $this->get_translation_ids( $source_id ) : array( $source_id );
		if ( empty( $source_ids ) ) {
			$source_ids = array( $source_id );
		}

		$created = array();
		foreach ( $source_ids as $source_translation_id ) {
			$original = get_post( $source_translation_id );
			if ( ! $original ) {
				continue;
			}
			$new_id = $this->duplicate_post( $original, $target_type );
			if ( is_wp_error( $new_id ) ) {
				wp_die( esc_html( $new_id->get_error_message() ), 500 );
			}
			$created[ $source_translation_id ] = $new_id;
		}

		if ( empty( $created ) ) {
			wp_die( esc_html__( 'The item could not be cloned.', 'wpml-post-cpt-cloner' ), 500 );
		}

		if ( $clone_translations && count( $created ) > 1 ) {
			$this->connect_wpml_translations( $source_ids, $created, $target_type );
		} elseif ( $clone_translations && count( $created ) === 1 ) {
			$this->copy_single_wpml_language( array_key_first( $created ), reset( $created ), $target_type );
		}

		$first_new_id = reset( $created );
		$redirect = add_query_arg(
			array(
				'post'             => $first_new_id,
				'action'           => 'edit',
				'wpcpc_cloned'     => count( $created ),
			),
			admin_url( 'post.php' )
		);
		wp_safe_redirect( $redirect );
		exit;
	}

	private function duplicate_post( $original, $target_type ) {
		$new_post = array(
			'post_type'      => $target_type,
			'post_status'    => 'draft',
			'post_title'     => $original->post_title . ' (Copy)',
			'post_content'   => $original->post_content,
			'post_excerpt'   => $original->post_excerpt,
			'post_author'    => get_current_user_id(),
			'menu_order'     => $original->menu_order,
			'comment_status' => $original->comment_status,
			'ping_status'    => $original->ping_status,
			'post_password'  => $original->post_password,
			'post_parent'    => 0,
		);

		$new_id = wp_insert_post( wp_slash( $new_post ), true );
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}

		$excluded_meta = array(
			'_edit_lock', '_edit_last', '_wp_old_date',
			'_wpml_word_count', '_icl_lang_duplicate_of',
		);
		$all_meta = get_post_meta( $original->ID );
		foreach ( $all_meta as $meta_key => $values ) {
			if ( in_array( $meta_key, $excluded_meta, true ) || 0 === strpos( $meta_key, '_wpml_' ) || 0 === strpos( $meta_key, '_icl_' ) ) {
				continue;
			}
			foreach ( $values as $value ) {
				add_post_meta( $new_id, $meta_key, maybe_unserialize( $value ) );
			}
		}

		$taxonomies = get_object_taxonomies( $target_type, 'names' );
		foreach ( $taxonomies as $taxonomy ) {
			if ( ! is_object_in_taxonomy( $target_type, $taxonomy ) ) {
				continue;
			}
			$term_ids = wp_get_object_terms( $original->ID, $taxonomy, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $term_ids ) && ! empty( $term_ids ) ) {
				wp_set_object_terms( $new_id, $term_ids, $taxonomy );
			}
		}

		$thumbnail_id = get_post_thumbnail_id( $original->ID );
		if ( $thumbnail_id ) {
			set_post_thumbnail( $new_id, $thumbnail_id );
		}

		update_post_meta( $new_id, self::META_KEY, $original->ID );
		return $new_id;
	}

	private function wpml_available() {
		return defined( 'ICL_SITEPRESS_VERSION' ) || has_filter( 'wpml_element_trid' );
	}

	private function get_translation_ids( $post_id ) {
		$element_type = apply_filters( 'wpml_element_type', get_post_type( $post_id ) );
		$trid = apply_filters( 'wpml_element_trid', null, $post_id, $element_type );
		if ( ! $trid ) {
			return array( $post_id );
		}
		$translations = apply_filters( 'wpml_get_element_translations', null, $trid, $element_type );
		if ( ! is_array( $translations ) ) {
			return array( $post_id );
		}
		$ids = array();
		foreach ( $translations as $translation ) {
			if ( ! empty( $translation->element_id ) ) {
				$ids[] = absint( $translation->element_id );
			}
		}
		return array_values( array_unique( $ids ) );
	}

	private function connect_wpml_translations( $source_ids, $created, $target_type ) {
		$element_type = apply_filters( 'wpml_element_type', $target_type );
		$new_trid = false;
		$first = true;
		$original_language = '';

		// Find the original language in the source translation group so WPML
		// can preserve both the group and the source/translation relationship.
		$source_element_type = apply_filters( 'wpml_element_type', get_post_type( reset( $source_ids ) ) );
		$source_trid = apply_filters( 'wpml_element_trid', null, reset( $source_ids ), $source_element_type );
		$source_translations = $source_trid ? apply_filters( 'wpml_get_element_translations', null, $source_trid, $source_element_type ) : array();
		if ( is_array( $source_translations ) ) {
			foreach ( $source_translations as $translation ) {
				if ( ! empty( $translation->original ) && ! empty( $translation->language_code ) ) {
					$original_language = $translation->language_code;
					break;
				}
			}
		}

		foreach ( $source_ids as $source_id ) {
			if ( empty( $created[ $source_id ] ) ) {
				continue;
			}
			$language = apply_filters( 'wpml_element_language_code', null, array(
				'element_id'   => $source_id,
				'element_type' => apply_filters( 'wpml_element_type', get_post_type( $source_id ) ),
			) );
			if ( ! $language ) {
				continue;
			}

			do_action( 'wpml_set_element_language_details', array(
				'element_id'           => $created[ $source_id ],
				'element_type'         => $element_type,
				'trid'                 => $first ? false : $new_trid,
				'language_code'        => $language,
				'source_language_code' => ( $original_language && $language !== $original_language ) ? $original_language : null,
				'check_duplicates'     => true,
			) );

			if ( $first ) {
				$new_trid = apply_filters( 'wpml_element_trid', null, $created[ $source_id ], $element_type );
				$first = false;
			}
		}
	}

	private function copy_single_wpml_language( $source_id, $new_id, $target_type ) {
		$language = apply_filters( 'wpml_element_language_code', null, array(
			'element_id'   => $source_id,
			'element_type' => apply_filters( 'wpml_element_type', get_post_type( $source_id ) ),
		) );
		if ( $language ) {
			do_action( 'wpml_set_element_language_details', array(
				'element_id'           => $new_id,
				'element_type'         => apply_filters( 'wpml_element_type', $target_type ),
				'trid'                 => false,
				'language_code'        => $language,
				'source_language_code' => null,
				'check_duplicates'     => true,
			) );
		}
	}

	public function admin_notices() {
		if ( empty( $_GET['wpcpc_cloned'] ) ) {
			return;
		}
		$count = absint( $_GET['wpcpc_cloned'] );
		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html( sprintf( _n( 'Successfully cloned %d item. The new copy is saved as a draft.', 'Successfully cloned %d items. The new copies are saved as drafts.', $count, 'wpml-post-cpt-cloner' ), $count ) )
		);
	}
}

new WPML_Post_CPT_Cloner();
