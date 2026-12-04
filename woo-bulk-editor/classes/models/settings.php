<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

final class WOOBE_SETTINGS {

	public $active_fields           = array();
	public $per_page                = 10;
	public $editable                = array();
	public $default_sort_by         = 'ID';
	public $default_sort            = 'desc';
	public $show_admin_bar_menu_btn = 1;
	public $show_thumbnail_preview  = 1;
	public $add_vars_to_var_title   = 1; // append variations to varitation title - this option is hidden and not optional else
	// public $price_round_decimals = 2; - use wc_get_price_decimals()
	// instead of checkboxes will be beauty switchers, but its will take more time for the table redrawing
	public $load_switchers              = 1;
	public $autocomplete_max_elem_count = 10;
	public $number_posts_processed      = 30;
	public $quick_search_fieds          = '';
	public $override_switcher_fieds     = '';
	public $vendor_roles                = '';
	public $sync_profiles               = 0;
	public $show_text_editor            = 0;
	public $no_order                    = array();
	private $options_key                = 'woobe_options_';
	public $storage_type = 'option';
	public $mcp_key = '';
	public $mcp_enabled = '';
	public $mcp_2fa = '';
	public $mcp_users = array(); // user ids granted personal MCP access, see ext/mcp/access.php
	private $global_option_keys         = array( 'vendor_roles', 'storage_type', 'mcp_key', 'mcp_enabled', 'mcp_2fa', 'mcp_users' );	public $current_user_role           = 'administrator';
	public $options_key_global          = '';
	// the only option keys that stored data may set on this object
	private $allowed_option_keys = array();
	public $autocomplet_txt_search      = 0;

	public function __construct() {
		global $WOOBE;
		$this->options_key_global = $this->options_key . 'global';

		$this->options_key .= apply_filters( 'woobe_settings_key_options', get_current_user_id() ); // we need do this to divide different users options set

		$user = wp_get_current_user();
		$role = (array) $user->roles;
		if ( ! isset( $role[0] ) && ( current_user_can( 'administrator' ) || array_intersect( apply_filters( 'woobe_permit_special_roles', array( 'administrator' ) ), $role ) ) ) {
			$role[0] = 'administrator';
		}

		$this->current_user_role = $role[0] ?? '';
		$this->allowed_option_keys = $this->get_allowed_option_keys();
		$this->init_fields();

		// ***

		$counter = 0;
		foreach ( $this->active_fields as $f ) {
			if ( $f['editable'] ) {
				$this->editable[] = $counter;
			}

			if ( ! $f['order'] ) {
				$this->no_order[] = $counter;
			}

			++$counter;
		}

		$this->no_order[] = count( $this->active_fields );

		// ***
		// init options values
		$options = $this->get_options();

		if ( ! empty( $options ) ) {
			if ( ! empty( $options['options'] ) and is_array( $options['options'] ) ) {
				foreach ( $options['options'] as $key => $v ) {
					if ( ! is_null( $v ) && in_array( $key, $this->allowed_option_keys, true ) ) {
						$this->$key = $v;
					}
				}
			}
		}
		
		// max per page to avoid 500 error on weak servers
		if ( intval( $this->per_page ) > 100 ) {
			$this->per_page = 100;
		}

		if ( intval( $this->per_page ) < 1 || $WOOBE->show_notes ) {
			$this->per_page = 10;
		}
		
		$this->per_page = intval( apply_filters( 'woobe_set_per_page_value', $this->per_page ) );
	}
	
	/**
	 * The only keys stored settings may set on this object: the settings the
	 * form renders (data/settings.php) plus the shop-wide ones. Never taken
	 * from the stored row itself, that row is what an attacker controls.
	 */
	private function get_allowed_option_keys() {
		$keys = array_keys( woobe_get_total_settings( array( 'default_sort_by' => array() ) ) );
		return array_values( array_unique( array_merge( $keys, $this->global_option_keys ) ) );
	}

	public function get_options() {
		$settings = get_option( $this->options_key );
		if ( ! empty( $settings ) ) {
			if ( ! isset( $settings['options'] ) || ! is_array( $settings['options'] ) ) {
				$settings['options'] = array();
			}
			$global_settings = get_option( $this->options_key_global );

			if ( ! is_array( $global_settings ) ) {
				$global_settings = array();
			}
			$settings['options'] = array_merge( $global_settings, $settings['options'] );
		}

		return $settings;
	}

	/**
	 * Saves the settings form.
	 *
	 * Shop wide options live in their own row and are only rendered for an
	 * administrator, so the same form posts a different set of fields depending
	 * on who is looking at it. That makes a plain overwrite dangerous: whatever
	 * the current user could not see would be wiped by his save. It also makes a
	 * plain merge wrong, because then nothing can ever be cleared.
	 *
	 * So the form states which settings it rendered. A key that was on screen is
	 * taken from the post, empty or not - that is a deliberate clear. A key that
	 * was not on screen keeps whatever is already stored. An old form that sends
	 * no list at all falls back to merging, which is the safe half.
	 */
	public function update_options( $options ) {

		$rendered = array();
		$declared = false;

		if ( isset( $options['rendered'] ) && is_array( $options['rendered'] ) ) {

			$declared = in_array( '__woobe_marker__', $options['rendered'], true );
			$rendered = array_map( 'sanitize_key', $options['rendered'] );
		}

		unset( $options['rendered'] );

		if ( isset( $options['options'] ) && is_array( $options['options'] ) ) {

			$posted_global = array();

			foreach ( $options['options'] as $key => $val ) {
				// anything that is not a known setting is dropped, never stored
				if ( ! in_array( $key, $this->allowed_option_keys, true ) ) {
					unset( $options['options'][ $key ] );
					continue;
				}
				
				if ( in_array( $key, $this->global_option_keys ) ) {
					$posted_global[ $key ] = $val;
					unset( $options['options'][ $key ] );
				}
			}

			if ( current_user_can( 'administrator' ) || in_array( $this->current_user_role, apply_filters( 'woobe_permit_special_roles', array( 'administrator' ) ) ) ) {

				$stored = get_option( $this->options_key_global );
				$stored = is_array( $stored ) ? $stored : array();

				foreach ( $this->global_option_keys as $key ) {

					// was on screen: take the posted value, empty included -
					// that is how the MCP key is regenerated, by clearing it
					if ( $declared && in_array( $key, $rendered, true ) ) {
						$stored[ $key ] = isset( $posted_global[ $key ] ) ? $posted_global[ $key ] : '';
						continue;
					}

					// was not on screen, or the form is too old to say: only a
					// value that actually arrived may change anything
					if ( isset( $posted_global[ $key ] ) ) {
						$stored[ $key ] = $posted_global[ $key ];
					}
				}

				update_option( $this->options_key_global, $stored, false );
			}
		}

		update_option( $this->options_key, $options, false );
	}

	public function get_fields( $use_roles = true ) {
		global $WOOBE;
		static $res = array(); // lets cache it as it uses many times

		if ( empty( $res )/* AND $use_cache */ ) {
			$fields = woobe_get_fields();

			// get all woocommerce attributes
			$attribute_taxonomies = wc_get_attribute_taxonomies();
			static $att_fileds    = array(); // static is for caching data
			if ( ! empty( $attribute_taxonomies ) ) {

				if ( empty( $att_fileds ) ) {
					$counter = 0;
					foreach ( $attribute_taxonomies as $a ) {

						$terms_arr = array();

						$terms = get_terms(
							array(
								'taxonomy'   => 'pa_' . $a->attribute_name,
								'hide_empty' => false,
							)
						);

						if ( ! empty( $terms ) ) {
							foreach ( $terms as $term ) {
								if ( is_object( $term ) ) {
									$terms_arr[ intval( $term->term_id ) ] = $term->name;
								}
							}
						}

						$direct = true;

						if ( $WOOBE->show_notes ) {
							$direct = false;
						}

						if ( $counter === 0 ) {
							$direct = true;
						}

						$att_fileds[ 'pa_' . $a->attribute_name ] = array(
							'show'                    => 0,
							'title'                   => $a->attribute_label,
							'name'                    => $a->attribute_name,
							'field_type'              => 'attribute',
							'type'                    => 'string',
							'editable'                => true,
							'edit_view'               => 'multi_select',
							// 'edit_view' => 'popup',
							'direct'                  => $direct,
							'select_options'          => $terms_arr,
							'order'                   => false,
							'prohibit_product_types'  => array( 'variation' ),
							'shop_manager_visibility' => 1,
						);

						++$counter;
					}
				}

				$fields = array_merge( $fields, $att_fileds );
			}

			// ***
			// get all products taxonomies
			$taxonomy_objects = get_object_taxonomies( 'product', 'objects' );
			unset( $taxonomy_objects['product_type'] );
			unset( $taxonomy_objects['product_visibility'] );
			unset( $taxonomy_objects['product_shipping_class'] );
			static $tax_fileds = array(); // static is for caching data
			if ( ! empty( $taxonomy_objects ) ) {

				if ( empty( $tax_fileds ) ) {
					$counter = 0;
					foreach ( $taxonomy_objects as $t ) {
						if ( substr( $t->name, 0, 3 ) === 'pa_' ) {
							continue; // attributes load above as field_type 'attribute'
						}

						// ***

						if ( $WOOBE->show_notes ) {
							$direct = false;
							if ( $t->name === 'product_cat' ) {
								$direct = true;
							}
						} else {
							$direct = true;
						}

						// ***

						if ( $counter === 0 ) {
							$direct = true;
						}

						$tax_fileds[ $t->name ] = array(
							'show'                    => 0,
							'title'                   => ucfirst( trim( str_replace( 'Product ', '', $t->label ) ) ),
							'field_type'              => 'taxonomy',
							'taxonomy'                => $t->name,
							'type'                    => 'array',
							'editable'                => true,
							'edit_view'               => 'popup',
							'order'                   => false,
							'direct'                  => $direct,
							'prohibit_product_types'  => array( 'variation' ),
							'shop_manager_visibility' => 1,
						);

						++$counter;
					}
				}

				$fields = array_merge( $fields, $tax_fileds );
			}

			// ***

			$options = $this->get_options();

			// apply saved options
			if ( ! empty( $options ) ) {
				if ( isset( $options['fields'] ) and ! empty( $options['fields'] ) and is_array( $options['fields'] ) ) {

					foreach ( $options['fields'] as $key => $v ) {

						if ( ! isset( $fields[ $key ] ) ) {
							continue; // key was removed or renamed
						}

						// ***
						if ( ! isset( $v['show'] ) ) {
							$v['show'] = 0;
						}
						$fields[ $key ]['show'] = intval( $v['show'] );

						if ( isset( $v['shop_manager_visibility'] ) ) {// because for shop manager its doesn exists
							if ( ! in_array( $key, array( '__checker', 'ID' ) ) ) {// this fields must be always visible!!
								if ( in_array( $this->current_user_role, apply_filters( 'woobe_permit_special_roles', array( 'administrator' ) ) ) ) {
									$fields[ $key ]['shop_manager_visibility'] = intval( $v['shop_manager_visibility'] );
								}
							}
						}

						if ( isset( $v['title'] ) ) {
							$title = wp_strip_all_tags( trim( $v['title'] ) );
							if ( ! empty( $title ) ) {
								if ( ! isset( $fields[ $key ]['title_static'] ) ) {
									$fields[ $key ]['title'] = $title;
								}
							}
						} else {
							$fields[ $key ]['title'] = '_';
						}
					}

					// ***

					foreach ( $options['fields'] as $key => $v ) {

						if ( ! isset( $fields[ $key ] ) ) {
							continue; // key was removed or renamed
						}

						// ***

						$res[ $key ] = $fields[ $key ];
					}

					// if in the future will be added new fields
					$diff = array_diff( array_keys( $fields ), array_keys( $res ) );
					if ( ! empty( $diff ) ) {
						foreach ( $diff as $fk ) {
							$res[ $fk ] = $fields[ $fk ];
						}
					}
				}
			} else {
				$res = $fields;
				// lets init options
				$options           = array();
				$options['fields'] = array();

				foreach ( $fields as $key => $f ) {
					$options['fields'][ $key ]['show']  = $f['show'];
					$options['fields'][ $key ]['title'] = $f['title'];
				}

				$this->update_options( $options );
			}

			// ***
		}

		// lets check restricions
		if ( ! in_array( $this->current_user_role, apply_filters( 'woobe_permit_special_roles', array( 'administrator' ) ) ) and $use_roles ) {

			static $ff = array();

			if ( empty( $ff ) ) {
				$ff = $res;
				// for correct filtering products manager needs all fields
				$shop_manager_visibility = $this->get_shop_manager_visibility();
				if ( is_array( $shop_manager_visibility ) and ! empty( $shop_manager_visibility ) ) {
					foreach ( $shop_manager_visibility as $key => $is ) {
						if ( intval( $is ) === 0 ) {
							unset( $ff[ $key ] );
						}
					}
				}
			}

			return $ff;
		}

		// ****
		return $res;
	}

	public function get_shop_manager_visibility() {
		static $shop_manager_visibility = array();

		if ( empty( $shop_manager_visibility ) ) {
			// not an array until an administrator saves the settings once: an
			// empty map then, so a reader never indexes into true
			$shop_manager_visibility = get_option( 'woobe_shop_manager_visibility', array() );

			if ( ! is_array( $shop_manager_visibility ) ) {
				$shop_manager_visibility = array();
			}
		}

		return $shop_manager_visibility;
	}

	private function init_fields() {

		$fields = $this->get_fields();

		foreach ( $fields as $key => $f ) {
			if ( $f['show'] ) {
				$this->active_fields[ $key ] = $f;
			}
		}

		// fix for stock_quantity + manage_stock
		if ( isset( $this->active_fields['stock_quantity'] ) ) {
			// $this->active_fields['manage_stock'] = $fields['manage_stock'];
			// $this->active_fields['stock_status'] = $fields['stock_status'];
		}
	}

	public function get_fields_keys() {
		return array_keys( $this->active_fields );
	}

	// by which column are products sorted after page loading
	public function get_default_sortby_col_num() {

		$col_num = 0;
		if ( empty( $this->default_sort_by ) ) {
			$this->default_sort_by = 'ID';
		}
		$keys = $this->get_fields_keys();

		if ( ! empty( $keys ) ) {
			foreach ( $keys as $counter => $key ) {
				if ( $key == $this->default_sort_by ) {
					$col_num = $counter;
					break;
				}
			}
		}

		return $col_num;
	}

	public function get_total_settings() {

		$default_sort_by = $this->active_fields;
		if ( ! empty( $default_sort_by ) ) {
			foreach ( $default_sort_by as $key => $f ) {
				if ( ! $f['order'] ) {
					unset( $default_sort_by[ $key ] );
				}
			}
		} else {
			$default_sort_by = array();
		}

		// ***

		$data                    = array();
		$data['default_sort_by'] = $default_sort_by;
		$settings                = woobe_get_total_settings( $data );
		foreach ( $settings as $key => $sett ) {
			$settings[ $key ]['value'] = $this->$key;
		}

		return $settings;
	}
}
