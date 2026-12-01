<?php
/**
 * General settings.
 *
 * @category Settings
 * @package  My Tickets
 * @author   Joe Dolson
 * @license  GPLv2
 * @link     https://www.joedolson.com/my-tickets/
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly

global $mt_settings_cache_valid;
$mt_settings_cache_valid = false;

/**
 * Custom sanitization for My Tickets templates. Sanitizes with wp_kses_post,
 * then restores single quote attribute wrappers.
 *
 * @param string $message Original value passed from $_POST.
 *
 * @return string
 */
function mt_custom_sanitize_messages( $message ) {
	$modified = wp_kses_post( wp_unslash( $message ) );
	$original = $message;

	return mt_kses_replacement( $modified, $original );
}

/**
 * Replace quotes that have been changed to double quotes by `wp_kses_hair` with single quotes.
 *
 * @param string $modified Templates that have been processed by `wp_kses`.
 * @param string $original Template originally passed to `wp_kses`.
 *
 * @return string Fixed template.
 */
function mt_kses_replacement( $modified, $original ) {
	// wp_kses_hair replaces single quoted attributes with double quotes, breaking templates.
	// Replace single quotes from the original string that are now double quotes.
	$original  = str_split( wp_unslash( $original ) );
	$sanitized = str_split( $modified );
	foreach ( $sanitized as $position => $char ) {
		if ( '"' === $char && $char !== $original[ $position ] ) {
			$sanitized[ $position ] = $original[ $position ];
		}
	}
	$template = implode( '', $sanitized );

	return $template;
}

/**
 * My Tickets general settings.
 *
 * @param array $post Unsanitized POST data.
 *
 * @return bool|string
 */
function mt_update_settings( $post ) {
	if ( isset( $post['mt-submit-settings'] ) ) {
		if ( isset( $post['_wpnonce'] ) && wp_verify_nonce( $post['_wpnonce'], 'my-tickets' ) && current_user_can( 'manage_options' ) ) {
			$post_messages    = $post['mt_messages'];
			$post             = map_deep( wp_unslash( $post ), 'sanitize_text_field' );
			$mt_to            = $post['mt_to']; // send to.
			$report_order     = $post['mt_report_order'];
			$report_direction = $post['mt_report_direction'];
			$default_report   = $post['mt_default_report'];
			$default_format   = $post['mt_default_format'];
			$mt_from          = is_email( $post['mt_from'] ); // send from.
			$mt_html_email    = ( isset( $post['mt_html_email'] ) ) ? 'true' : 'false'; // send as HTML.
			$mt_post_types    = ( isset( $post['mt_post_types'] ) ) ? $post['mt_post_types'] : array();
			array_push( $mt_post_types, 'mc-events' );

			$styles = mt_get_settings( 'style_vars' );
			if ( ! empty( $post['style_vars'] ) ) {
				if ( isset( $post['new_style_var'] ) ) {
					$key = sanitize_text_field( $post['new_style_var']['key'] );
					$val = sanitize_text_field( $post['new_style_var']['val'] );
					if ( $key && $val ) {
						if ( 0 !== strpos( $key, '--' ) ) {
							$key = '--' . $key;
						}
						$styles[ $key ] = $val;
					}
				}
				foreach ( $post['style_vars'] as $key => $value ) {
					if ( '' !== trim( $value ) ) {
						$styles[ $key ] = sanitize_text_field( $value );
					}
				}
				if ( isset( $post['delete_var'] ) ) {
					$delete = map_deep( $post['delete_var'], 'sanitize_text_field' );
					foreach ( $delete as $del ) {
						unset( $styles[ $del ] );
					}
				}
			}
			// Messages require sanitizing that preserves HTML and line breaks.
			$messages = map_deep( $post_messages, 'mt_custom_sanitize_messages' );
			$settings = array(
				'messages'            => $messages,
				'mt_post_types'       => $mt_post_types,
				'mt_to'               => $mt_to,
				'mt_from'             => $mt_from,
				'mt_html_email'       => $mt_html_email,
				'style_vars'          => $styles,
				'mt_report_order'     => $report_order,
				'mt_report_direction' => $report_direction,
				'mt_default_report'   => $default_report,
				'mt_default_format'   => $default_format,
			);
			$settings = apply_filters( 'mt_update_settings', $settings, $post );
			$settings = array_merge( get_option( 'mt_settings', array() ), $settings );
			update_option( 'mt_settings', $settings );
			$messages = apply_filters( 'mt_update_settings', '', $post );

			return '<div class="updated"><p><strong>' . __( 'My Tickets Settings saved', 'my-tickets' ) . "</strong></p>$messages</div>";
		}
	}
	$return = mt_import_settings();
	if ( $return ) {
		return '<div class="updated"><p>' . $return . '</p></div>';
	}

	return false;
}

/**
 * Generate URL to export settings.
 */
function mt_export_settings_url() {
	$nonce = wp_create_nonce( 'mt-export-settings' );
	$url   = add_query_arg( 'mt-export-settings', $nonce, admin_url( 'admin.php?my-tickets' ) );

	return $url;
}

/**
 * Get My Tickets options.
 *
 * @param string $setting A key in the settings array.
 * @param bool   $bypass_cache Whether to bypass the static cache. Defaults to false.
 *
 * @return array
 */
function mt_get_settings( $setting = '', $bypass_cache = false ) {
	global $mt_settings_cache_valid;
	static $options = null;

	if ( $options && ! $bypass_cache && $mt_settings_cache_valid ) {
		if ( ! empty( $setting ) && isset( $options[ $setting ] ) ) {
			return $options[ $setting ];
		}

		return $options;
	}

	$options  = ( ! is_array( get_option( 'mt_settings' ) ) ) ? array() : get_option( 'mt_settings' );
	$defaults = mt_default_settings();
	// Update settings structure for ticketing models if needed.
	if ( isset( $options['defaults'] ) && isset( $options['defaults']['counting_method'] ) ) {
		$type                         = $options['defaults']['counting_method'];
		$options['defaults'][ $type ] = $options['defaults'];
		$models                       = array_merge( $defaults['defaults'], $options['defaults'] );
		$options['defaults']          = $models;
	}
	$options = array_merge( $defaults, $options );

	if ( ! $bypass_cache ) {
		$mt_settings_cache_valid = true;
	}

	if ( ! empty( $setting ) && isset( $options[ $setting ] ) ) {
		return $options[ $setting ];
	}

	return $options;
}

/**
 * Clear the settings cache when settings are updated.
 *
 * @param mixed $old_value Old option value.
 * @param mixed $new_value New option value.
 */
function mt_clear_settings_cache_on_update( $old_value, $new_value ) {
	if ( $old_value !== $new_value ) {
		global $mt_settings_cache_valid;
		$mt_settings_cache_valid = false;
	}
}

add_action( 'update_option_mt_settings', 'mt_clear_settings_cache_on_update', 10, 2 );

/**
 * Export settings
 */
function mt_export_settings() {
	if ( isset( $_GET['mt-export-settings'] ) && current_user_can( 'manage_options' ) ) {
		$nonce = wp_verify_nonce( $_GET['mt-export-settings'], 'mt-export-settings' );
		if ( $nonce ) {
			$date     = gmdate( 'Y-m-d', current_time( 'timestamp' ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
			$settings = get_option( 'mt_settings' );
			header( 'Content-Type: application/json' );
			header( 'Content-Disposition: attachment; filename=my-tickets-' . sanitize_title( get_bloginfo( 'name' ) ) . '-' . $date . '.json' );
			header( 'Pragma: no-cache' );
			wp_send_json( $settings, 200 );
		}
	}
}
add_action( 'admin_init', 'mt_export_settings' );

/**
 * Import settings
 */
function mt_import_settings() {
	if ( isset( $_FILES['mt-import-settings'] ) ) {
		$options = ( ! is_array( get_option( 'mt_settings' ) ) ) ? array() : get_option( 'mt_settings' );
		$nonce   = wp_verify_nonce( $_POST['_wpnonce'], 'my-tickets-nonce' );
		if ( $nonce && current_user_can( 'manage_options' ) ) {
			$size = isset( $_FILES['mt-import-settings']['size'] ) ? absint( $_FILES['mt-import-settings']['size'] ) : 0;
			$name = isset( $_FILES['mt-import-settings']['tmp_name'] ) ? sanitize_text_field( $_FILES['mt-import-settings']['tmp_name'] ) : '';
			global $wp_filesystem;
			require_once ABSPATH . '/wp-admin/includes/file.php';
			WP_Filesystem();

			$settings = ( 0 !== $size ) ? $wp_filesystem->get_contents( $name ) : false;
			if ( ! $settings ) {
				$return = __( 'No settings file provided.', 'my-tickets' );
			} else {
				$settings = json_decode( $settings, ARRAY_A );
				if ( null === $settings ) {
					$return = json_last_error();
				} else {
					$settings = map_deep( $settings, 'sanitize_textarea_field' );
					// Remove the My Tickets page IDs from imported settings. Set to local value if present.
					$pages = array( 'mt_purchase_page', 'mt_receipt_page', 'mt_tickets_page' );
					foreach ( $pages as $page ) {
						if ( isset( $settings[ $page ] ) ) {
							if ( $options[ $page ] ) {
								$settings[ $page ] = $options[ $page ];
							} else {
								unset( $settings[ $page ] );
							}
						}
					}
					update_option( 'mt_settings', $settings );
					$return = __( 'My Tickets settings have been replaced with the imported values.', 'my-tickets' );
				}
			}
			return $return;
		}
	}
	return '';
}

/**
 * Generate settings form.
 */
function mt_settings() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing
	$response = mt_update_settings( $_POST );
	$options  = mt_get_settings();

	$mt_report_order     = $options['mt_report_order'];
	$mt_report_direction = $options['mt_report_direction'];
	$mt_default_report   = $options['mt_default_report'];
	$mt_default_format   = $options['mt_default_format'];

	$post_types    = get_post_types( array( 'public' => true ), 'objects' );
	$mt_post_types = $options['mt_post_types'];
	if ( ! is_array( $mt_post_types ) ) {
		$mt_post_types = array();
	}
	$mt_post_type_options = '';

	foreach ( $post_types as $type ) {
		if ( 'mc-events' === $type->name ) {
			continue;
		}
		if ( in_array( $type->name, $mt_post_types, true ) ) {
			$selected = ' checked="checked"';
		} else {
			$selected = '';
		}
		$mt_post_type_options .= "<li><input type='checkbox' name='mt_post_types[]' id='mt_$type->name' value='$type->name' $selected> <label for='mt_$type->name'>" . esc_html( $type->labels->name ) . '</label></li>';
	}
	?>
	<div class="wrap my-tickets" id="mt_settings">
		<h1><?php esc_html_e( 'Event Registrations', 'my-tickets' ); ?></h1>
		<?php echo wp_kses_post( $response ); ?>
		<div class="postbox-container jcd-wide">
			<div class="metabox-holder">

				<div class="ui-sortable meta-box-sortables">
					<div class="postbox">
						<h2 class="hndle"><?php esc_html_e( 'My Tickets Event Registration Settings', 'my-tickets' ); ?></h2>

						<div class="inside">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=my-tickets' ) ); ?>">
								<div><input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'my-tickets' ) ); ?>" /></div>
								<fieldset>
									<legend><?php esc_html_e( 'Post types enabled for ticketing', 'my-tickets' ); ?></legend>
									<ul class="checkboxes">
										<?php echo wp_kses( $mt_post_type_options, mt_kses_elements() ); ?>
									</ul>
								</fieldset>
								<fieldset class="mt-flex">
									<legend><?php esc_html_e( 'Report Settings', 'my-tickets' ); ?></legend>
									<p>
										<label for="mt_report_order"><?php esc_html_e( 'Event selector order', 'my-tickets' ); ?></label><br>
										<select id="mt_report_order" name="mt_report_order">
											<option value="event" <?php selected( 'event', $mt_report_order ); ?>><?php esc_html_e( 'Event Name', 'my-tickets' ); ?></option>
											<option value="date" <?php selected( 'date', $mt_report_order ); ?>><?php esc_html_e( 'Event Date', 'my-tickets' ); ?></option>
										</select>
									</p>
									<p>
										<label for="mt_report_direction"><?php esc_html_e( 'Event selector sort direction', 'my-tickets' ); ?></label><br>
										<select id="mt_report_direction" name="mt_report_direction">
											<option value="asc" <?php selected( 'asc', $mt_report_direction ); ?>><?php esc_html_e( 'Ascending', 'my-tickets' ); ?></option>
											<option value="desc" <?php selected( 'desc', $mt_report_direction ); ?>><?php esc_html_e( 'Descending', 'my-tickets' ); ?></option>
										</select>
									</p>
									<p>
										<label for="mt_default_report"><?php esc_html_e( 'Default Report Type', 'my-tickets' ); ?></label><br>
										<select id="mt_default_report" name="mt_default_report">
											<option value="tickets" <?php selected( 'tickets', $mt_default_report ); ?>><?php esc_html_e( 'Tickets', 'my-tickets' ); ?></option>
											<option value="purchases" <?php selected( 'purchases', $mt_default_report ); ?>><?php esc_html_e( 'Purchases', 'my-tickets' ); ?></option>
										</select>
									</p>
									<p>
										<label for="mt_default_format"><?php esc_html_e( 'Default Report Format', 'my-tickets' ); ?></label><br>
										<select id="mt_default_format" name="mt_default_format">
											<option value="view" <?php selected( 'view', $mt_default_format ); ?>><?php esc_html_e( 'View', 'my-tickets' ); ?></option>
											<option value="csv" <?php selected( 'csv', $mt_default_format ); ?>><?php esc_html_e( 'CSV', 'my-tickets' ); ?></option>
										</select>
									</p>
								</fieldset>
								<br />
								<fieldset class="mt-ticket-notifications">
									<legend><?php esc_html_e( 'Ticket Purchase Messages', 'my-tickets' ); ?></legend>
									<?php
										/**
										 * Filter the ticket purchase message settings fields.
										 *
										 * @hook mt_settings_fields
										 *
										 * @param string $fields  The HTML output of the settings fields.
										 * @param array  $options The current options array.
										 */
										$fields = apply_filters( 'mt_settings_fields', '', $options );
										echo wp_kses( $fields, mt_kses_elements() );
									?>
									<p>
										<input type="checkbox" id="mt_html_email" name="mt_html_email" <?php checked( true, mt_is_checked( 'mt_html_email', 'true', $options ) ); ?> />
										<label for="mt_html_email"><?php esc_html_e( 'Send email as HTML.', 'my-tickets' ); ?></label>
									</p>
									<div class="mt-flex">
										<p>
											<label for="mt_to"><?php esc_html_e( 'Send to:', 'my-tickets' ); ?></label><br/>
											<input type="text" name="mt_to" id="mt_to" class="widefat" value="<?php echo ( '' === $options['mt_to'] ) ? esc_attr( get_bloginfo( 'admin_email' ) ) : esc_attr( wp_unslash( $options['mt_to'] ) ); ?>"/>
										</p>
										<p>
											<label for="mt_from"><?php esc_html_e( 'Send from:', 'my-tickets' ); ?></label><br/>
											<input type="text" name="mt_from" id="mt_from" class="widefat" value="<?php echo ( '' === $options['mt_from'] ) ? esc_attr( get_bloginfo( 'admin_email' ) ) : esc_attr( wp_unslash( $options['mt_from'] ) ); ?>"/>
										</p>
									</div>
									<?php
									$tabs         = '';
									$status_types = array(
										'completed' => esc_html__( 'Completed', 'my-tickets' ),
										'failed'    => esc_html__( 'Failed', 'my-tickets' ),
										'refunded'  => esc_html__( 'Refunded', 'my-tickets' ),
										'interim'   => esc_html__( 'Offline & Pending', 'my-tickets' ),
									);
									/**
									 * Filter the status types for ticket notifications.
									 *
									 * @hook mt_status_types
									 * @since 2.3.3
									 *
									 * @param array $status_types Array of status types.
									 */
									$status_types = apply_filters( 'mt_status_types', $status_types );
									foreach ( $status_types as $type => $status_type ) {
										$tabs .= "<li><button id='tab_mt_" . esc_attr( $type ) . "' role='tab' type='button' aria-selected='false' aria-controls='" . esc_attr( $type ) . "'>" . esc_html( $status_type ) . '</button></li>';
									}
									?>
									<div class='mt-notifications'>
										<div class='mt-tabs mt-settings'>
											<ul class='tabs' role="tablist">
												<?php echo wp_kses_post( $tabs ); ?>
											</ul>
											<?php
											foreach ( $status_types as $type => $status_type ) {
												$messages           = isset( $options['messages'][ $type ] ) ? $options['messages'][ $type ] : array();
												$admin_messages     = isset( $messages['admin'] ) ? $messages['admin'] : array();
												$purchaser_messages = isset( $messages['purchaser'] ) ? $messages['purchaser'] : array();
												?>
												<div class='wptab mt_<?php echo esc_attr( $type ); ?>' id='<?php echo esc_attr( $type ); ?>' role='tabpanel' aria-labelledby='tab_mt_<?php echo esc_attr( $type ); ?>'>
													<fieldset>
														<legend><?php esc_html_e( 'Sent to administrators', 'my-tickets' ); ?></legend>
														<ul>
															<li>
																<label for="mt_messages_<?php echo esc_attr( $type ); ?>_admin_subject">
																	<?php
																	// Translators: message status: Completed, Failed, Refunded, or Offline & Pending.
																	printf( esc_html__( '%s - Administrator Subject', 'my-tickets' ), esc_html( $status_type ) );
																	?>
																</label><br/>
																<input type="text" name="mt_messages[<?php echo esc_attr( $type ); ?>][admin][subject]" id="mt_messages_<?php echo esc_attr( $type ); ?>_admin_subject" class="widefat" value="<?php echo esc_attr( wp_unslash( $admin_messages['subject'] ?? '' ) ); ?>"/>
															</li>
															<li>
																<label for="mt_messages_<?php echo esc_attr( $type ); ?>_admin_body">
																	<?php
																	// Translators: message status: Completed, Failed, Refunded, or Offline & Pending.
																	printf( esc_html__( '%s - Administrator Message', 'my-tickets' ), esc_html( $status_type ) );
																	?>
																</label><br/>
																<textarea class="widefat mt-code-editor" name="mt_messages[<?php echo esc_attr( $type ); ?>][admin][body]" id="mt_messages_<?php echo esc_attr( $type ); ?>_admin_body" rows="12" cols="60"><?php echo esc_textarea( wp_unslash( $admin_messages['body'] ?? '' ) ); ?></textarea>
															</li>
														</ul>
													</fieldset>
													<fieldset>
														<legend><?php esc_html_e( 'Sent to purchaser', 'my-tickets' ); ?></legend>
														<ul>
															<li>
																<label for="mt_messages_<?php echo esc_attr( $type ); ?>_purchaser_subject">
																	<?php
																	// Translators: message status: Completed, Failed, Refunded, or Offline & Pending.
																	printf( esc_html__( '%s - Purchaser Subject', 'my-tickets' ), esc_html( $status_type ) );
																	?>
																</label><br/>
																<input type="text" name="mt_messages[<?php echo esc_attr( $type ); ?>][purchaser][subject]" id="mt_messages_<?php echo esc_attr( $type ); ?>_purchaser_subject" class="widefat" value="<?php echo esc_attr( wp_unslash( $purchaser_messages['subject'] ?? '' ) ); ?>"/>
															</li>
															<li>
																<label for="mt_messages_<?php echo esc_attr( $type ); ?>_purchaser_body">
																	<?php
																	// Translators: message status: Completed, Failed, Refunded, or Offline & Pending.
																	printf( esc_html__( '%s - Purchaser Message', 'my-tickets' ), esc_html( $status_type ) );
																	?>
																</label><br/>
																<textarea class="widefat mt-code-editor" name="mt_messages[<?php echo esc_attr( $type ); ?>][purchaser][body]" id="mt_messages_<?php echo esc_attr( $type ); ?>_purchaser_body" rows="12" cols="60"><?php echo esc_textarea( wp_unslash( $purchaser_messages['body'] ?? '' ) ); ?></textarea>
															</li>
														</ul>
													</fieldset>
												</div>
												<?php
											}
											?>
										</div>
										<?php
										$tags = array(
											'receipt',
											'tickets',
											'ticket_ids',
											'name',
											'blogname',
											'total',
											'key',
											'purchase',
											'address',
											'gateway_notes',
											'transaction',
											'transaction_id',
											'amount_due',
											'method',
											'handling',
											'shipping',
											'phone',
											'vat',
											'purchase_ID',
											'purchase_edit',
											'buyer_email',
											'event_notes',
											'bulk_tickets',
											'date',
											'time',
										);
										// Add custom fields to display of template tags.
										$custom_fields = mt_get_custom_fields( 'tags' );
										foreach ( $custom_fields as $name => $field ) {
											$tags[] = $name;
										}
										/**
										 * Filter cart custom fields when generating template tags.
										 *
										 * @hook mt_cart_custom_fields
										 *
										 * @param array  $fields Array of defined custom fields. Initialized as empty array.
										 * @param array  $empty Empty array; not used in this context.
										 * @param string $context Rendering context.
										 */
										$cart_custom_fields = apply_filters( 'mt_cart_custom_fields', array(), array(), 'tags' );
										foreach ( $cart_custom_fields as $name => $field ) {
											$tags[] = $name;
										}
										// Add custom tags that are not also custom fields.
										$tags      = apply_filters( 'mt_display_tags', $tags );
										$tags      = array_map( 'mt_array_code', $tags );
										$available = implode( ', ', $tags );
										?>
										<p><em>
										<?php
										// Translators: list of template tags.
										echo wp_kses_post( sprintf( __( 'Available template tags: %s', 'my-tickets' ), $available ) );
										?>
										</em></p>
									</div>
								</fieldset>
								<fieldset class="mt-css-variables">
									<legend><?php esc_html_e( 'CSS Variables', 'my-tickets' ); ?></legend>
									<?php
									$output = '';
									$styles = mt_get_settings( 'style_vars' );
									$styles = mt_style_variables( $styles );
									foreach ( $styles as $var => $style ) {
										$var_id = 'mt' . sanitize_key( $var );
										if ( ! in_array( $var, array_keys( mt_style_variables() ), true ) ) {
											// Translators: CSS variable name.
											$delete = " <input type='checkbox' id='delete_var_$var_id' name='delete_var[]' value='" . esc_attr( $var ) . "' /><label for='delete_var_$var_id'>" . sprintf( esc_html__( 'Delete %s', 'my-tickets' ), '<span class="screen-reader-text">' . $var . '</span>' ) . '</label>';
										} else {
											$delete = '';
										}
										$output .= "<li><label for='$var_id'>" . esc_html( $var ) . "</label><br /><input class='mt-color-input' type='text' id='$var_id' data-variable='$var' name='style_vars[$var]' value='" . esc_attr( $style ) . "' />$delete</li>";
									}
									if ( $output ) {
										echo wp_kses( "<ul class='checkboxes'>$output</ul>", mt_kses_elements() );
									}
									?>
									<div class="mt-new-variable">
										<p>
											<label for='new_style_var_key'><?php esc_html_e( 'New variable', 'my-tickets' ); ?></label><br />
											<input type='text' name='new_style_var[key]' id='new_style_var_key' />
										</p>
										<p>
											<label for='new_style_var_val'><?php esc_html_e( 'Value', 'my-tickets' ); ?></label><br />
											<input type='text' class="mt-color-input" name='new_style_var[val]' id='new_style_var_val' />
										</p>
									</div>
								</fieldset>
								<p class="mt-save-settings"><input type="submit" name="mt-submit-settings" class="button-primary" value="<?php esc_html_e( 'Save Settings', 'my-tickets' ); ?>"/></p>
							</form>
						</div>
					</div>
				</div>
				<div class="ui-sortable meta-box-sortables">
					<div class="postbox">
						<h2 class="hndle"><?php esc_html_e( 'Import and Export Settings', 'my-tickets' ); ?></h2>
						<div class="inside">
							<p><a href="<?php echo esc_url( mt_export_settings_url() ); ?>"><?php esc_html_e( 'Export settings', 'my-tickets' ); ?></a></p>
							<form method="POST" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin.php?page=my-tickets' ) ); ?>">
								<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'my-tickets-nonce' ) ); ?>" />
								<p class="mt-input-settings">
									<label for="mt-import-settings"><?php esc_html_e( 'Import Settings', 'my-tickets' ); ?></label>
									<input type="file" name="mt-import-settings" id="mt-import-settings" accept="application/json" />
									<input type="submit" class="button-secondary" value="<?php esc_html_e( 'Import Settings', 'my-tickets' ); ?>">
								</p>
							</form>
						</div>
					</div>
				</div>
				<div class="ui-sortable meta-box-sortables">
					<div class="postbox">
						<h2 class="hndle"><?php esc_html_e( 'Premium Add-on License Keys', 'my-tickets' ); ?></h2>
						<?php
						if ( isset( $_POST['mt_license_keys'] ) && wp_verify_nonce( $_POST['_wpnonce_tickets'], 'my-tickets-licensing' ) ) {
							/**
							 * Return messages when saving licenses for premium add-ons.
							 *
							 * @hook mt_save_license
							 *
							 * @param string $response Empty string by default.
							 * @param array  $post $_POST data, unsanitized.
							 */
							$responses = apply_filters( 'mt_save_license', '', $_POST );
							if ( $responses ) {
								wp_admin_notice(
									'<ul>' . $responses . '</ul>',
									array(
										'type'           => 'success',
										'dismiss'        => true,
										'paragraph_wrap' => false,
									)
								);
							}
						}
						?>
						<div class="inside">
							<?php
							$fields = apply_filters( 'mt_license_fields', '' );
							if ( '' !== $fields ) {
								?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=my-tickets' ) ); ?>">
								<div>
									<input type="hidden" name="mt_license_keys" value="saved" />
									<input type="hidden" name="_wpnonce_tickets" value="<?php echo esc_attr( wp_create_nonce( 'my-tickets-licensing' ) ); ?>"/>
								</div>
								<div class="mt-flex">
									<?php echo wp_kses( $fields, mt_kses_elements() ); ?>
								</div>
								<p><input type="submit" name="mt-submit-settings" class="button-primary" value="<?php esc_html_e( 'Save License Keys', 'my-tickets' ); ?>"/></p>
							</form>
								<?php
							} else {
								// Translators: URL to purchase add-ons.
								echo wp_kses_post( '<p>' . sprintf( __( 'If you install any <a href="%s">My Tickets Premium Add-ons</a>, the license fields will appear here.', 'my-tickets' ), 'https://www.joedolson.com/my-tickets/add-ons/' ) . '</p>' );
							}
							?>
						</div>
					</div>
				</div>
			</div>
		</div>
		<?php mt_show_support_box(); ?>
	</div>
	<?php
	// creates settings page for My tickets.
}

/**
 * Display a set of array values for template tags.
 *
 * @param string $k Array value.
 *
 * @return string
 */
function mt_array_code( $k ) {
	return '<code>{' . $k . '}</code>';
}

add_action( 'admin_enqueue_scripts', 'mt_wp_enqueue_scripts' );
/**
 * Enqueue admin scripts and styles.
 */
function mt_wp_enqueue_scripts() {
	global $current_screen;
	$version = ( true === SCRIPT_DEBUG ) ? wp_rand( 10000, 100000 ) : mt_get_current_version();
	$options = mt_get_settings();
	if ( $current_screen && ( 'toplevel_page_my-tickets' === $current_screen->id || 'my-tickets_page_mt-ticketing' === $current_screen->id ) ) {
		$firstitem = ( 'toplevel_page_my-tickets' === $current_screen->id ) ? 'completed' : 'discrete';
		wp_enqueue_script( 'mt.tabs', plugins_url( 'js/tabs.js', __FILE__ ), array( 'jquery' ), $version, true );
		wp_localize_script(
			'mt.tabs',
			'mtTabs',
			array(
				'firstItem' => $firstitem,
			)
		);
	}
	if ( $current_screen && ( 'my-tickets_page_mt-ticketing' === $current_screen->id || ( 'post' === $current_screen->base && in_array( $current_screen->id, $options['mt_post_types'], true ) ) || ( 'toplevel_page_my-calendar' === $current_screen->base ) ) ) {
		wp_register_script( 'mt.duet', plugins_url( 'js/duet/duet.js', __FILE__ ), array(), $version, true );
		wp_enqueue_style( 'mt.duet', plugins_url( 'js/duet/themes/default.css', __FILE__ ), array(), $version );
		wp_enqueue_script( 'mt.add', plugins_url( 'js/pricing-table.js', __FILE__ ), array( 'jquery', 'mt.duet' ), $version, true );
		wp_localize_script(
			'mt.add',
			'mt',
			array(
				'delete'   => __( 'Delete', 'my-tickets' ),
				'undo'     => __( 'Undo Deletion', 'my-tickets' ),
				'action'   => 'mt_ajax_load_model',
				'security' => wp_create_nonce( 'mt-load-model' ),
			)
		);
		wp_localize_script(
			'mt.duet',
			'duetLocalization',
			array(
				'buttonLabel'         => __( 'Choose date', 'my-tickets' ),
				'placeholder'         => 'YYYY-MM-DD',
				'selectedDateMessage' => __( 'Selected date is', 'my-tickets' ),
				'prevMonthLabel'      => __( 'Previous month', 'my-tickets' ),
				'nextMonthLabel'      => __( 'Next month', 'my-tickets' ),
				'monthSelectLabel'    => __( 'Month', 'my-tickets' ),
				'yearSelectLabel'     => __( 'Year', 'my-tickets' ),
				'closeLabel'          => __( 'Close window', 'my-tickets' ),
				'keyboardInstruction' => __( 'You can use arrow keys to navigate dates', 'my-tickets' ),
				'calendarHeading'     => __( 'Choose a date', 'my-tickets' ),
				'dayNames'            => array(
					date_i18n( 'D', strtotime( 'Sunday' ) ),
					date_i18n( 'D', strtotime( 'Monday' ) ),
					date_i18n( 'D', strtotime( 'Tuesday' ) ),
					date_i18n( 'D', strtotime( 'Wednesday' ) ),
					date_i18n( 'D', strtotime( 'Thursday' ) ),
					date_i18n( 'D', strtotime( 'Friday' ) ),
					date_i18n( 'D', strtotime( 'Saturday' ) ),
				),
				'monthNames'          => array(
					date_i18n( 'F', strtotime( 'January 1' ) ),
					date_i18n( 'F', strtotime( 'February 1' ) ),
					date_i18n( 'F', strtotime( 'March 1' ) ),
					date_i18n( 'F', strtotime( 'April 1' ) ),
					date_i18n( 'F', strtotime( 'May 1' ) ),
					date_i18n( 'F', strtotime( 'June 1' ) ),
					date_i18n( 'F', strtotime( 'July 1' ) ),
					date_i18n( 'F', strtotime( 'August 1' ) ),
					date_i18n( 'F', strtotime( 'September 1' ) ),
					date_i18n( 'F', strtotime( 'October 1' ) ),
					date_i18n( 'F', strtotime( 'November 1' ) ),
					date_i18n( 'F', strtotime( 'December 1' ) ),
				),
				'monthNamesShort'     => array(
					date_i18n( 'M', strtotime( 'January 1' ) ),
					date_i18n( 'M', strtotime( 'February 1' ) ),
					date_i18n( 'M', strtotime( 'March 1' ) ),
					date_i18n( 'M', strtotime( 'April 1' ) ),
					date_i18n( 'M', strtotime( 'May 1' ) ),
					date_i18n( 'M', strtotime( 'June 1' ) ),
					date_i18n( 'M', strtotime( 'July 1' ) ),
					date_i18n( 'M', strtotime( 'August 1' ) ),
					date_i18n( 'M', strtotime( 'September 1' ) ),
					date_i18n( 'M', strtotime( 'October 1' ) ),
					date_i18n( 'M', strtotime( 'November 1' ) ),
					date_i18n( 'M', strtotime( 'December 1' ) ),
				),
				'locale'              => str_replace( '_', '-', get_locale() ),
			)
		);
	}
	if ( $current_screen && ( 'my-tickets_page_mt-payment' === $current_screen->id || 'my-tickets_page_mt-gateway' === $current_screen->id ) ) {
		wp_enqueue_script( 'jquery-ui-autocomplete' );
		wp_enqueue_script( 'mt.tabs', plugins_url( 'js/tabs.js', __FILE__ ), array( 'jquery' ), $version, false );
		wp_localize_script(
			'mt.tabs',
			'mtTabs',
			array(
				'firstItem' => $options['mt_default_gateway'],
			)
		);
		wp_enqueue_script(
			'mt.functions',
			plugins_url( 'js/jquery.functions.js', __FILE__ ),
			array(
				'jquery',
				'jquery-ui-autocomplete',
			),
			$version,
			false
		);
		wp_localize_script(
			'mt.functions',
			'mtAjax',
			array(
				'action'   => 'mt_post_lookup',
				'security' => wp_create_nonce( 'mt-post-lookup' ),
			)
		);
	} elseif ( $current_screen && 'my-tickets_page_mt-reports' === $current_screen->id ) {
		wp_enqueue_script( 'mt.tabs', plugins_url( 'js/tabs.js', __FILE__ ), array( 'jquery' ), $version, false );
		wp_localize_script(
			'mt.tabs',
			'mtTabs',
			array(
				'firstItem' => ( isset( $_GET['mt-event-report'] ) ) ? 'mt_completed' : 'mt_by_date', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			)
		);
	}
	if ( 'mt-payments' === $current_screen->post_type ) {
		wp_enqueue_script( 'mt.payments', plugins_url( 'js/jquery.payments.js', __FILE__ ), array( 'jquery', 'wp-a11y' ), $version, false );
		wp_localize_script(
			'mt.payments',
			'mt_data',
			array(
				'action'       => 'move_ticket',
				'deleteaction' => 'delete_ticket',
				'security'     => wp_create_nonce( 'mt-move-ticket' ),
			)
		);
		wp_enqueue_script(
			'mt.functions',
			plugins_url( 'js/jquery.functions.js', __FILE__ ),
			array(
				'jquery',
				'jquery-ui-autocomplete',
			),
			$version,
			false
		);
		wp_localize_script(
			'mt.functions',
			'mtAjax',
			array(
				'action'   => 'mt_event_lookup',
				'security' => wp_create_nonce( 'mt-event-lookup' ),
			)
		);
	}
	if ( ( 'post' === $current_screen->base && in_array( $current_screen->id, $options['mt_post_types'], true ) ) || 'toplevel_page_my-calendar' === $current_screen->base ) {
		wp_enqueue_script( 'mt.show', plugins_url( 'js/jquery.showfields.js', __FILE__ ), array( 'jquery' ), $version, true );
		wp_localize_script(
			'mt.show',
			'mtShow',
			array(
				// translators: quantity of time in H:MM format.
				'expireAfter'  => __( '%s after the event starts.', 'my-tickets' ),
				// translators: quantity of time in H:MM format.
				'expireBefore' => __( '%s before the event starts.', 'my-tickets' ),
			)
		);
	}
}

/**
 * Generate date picker output.
 *
 * @param array $args Array of field arguments.
 *
 * @return string
 */
function mt_datepicker_html( $args ) {
	$sweek    = absint( get_option( 'start_of_week' ) );
	$firstday = ( 1 === $sweek || 0 === $sweek ) ? $sweek : 0;

	$id       = isset( $args['id'] ) ? esc_attr( $args['id'] ) : 'id_arg_missing';
	$name     = isset( $args['name'] ) ? esc_attr( $args['name'] ) : 'name_arg_missing';
	$value    = isset( $args['value'] ) ? esc_attr( $args['value'] ) : '';
	$required = isset( $args['required'] ) ? 'required' : '';
	$output   = "<duet-date-picker first-day-of-week='$firstday' identifier='$id' name='$name' value='$value' $required></duet-date-picker><input type='date' id='$id' name='$name' value='$value' $required class='duet-fallback' />";
	/**
	 * Filter the My Tickets datepicker output.
	 *
	 * @hook mt_datepicker_html
	 *
	 * @param string $output Default datepicker output.
	 * @param array  $args Datepicker setup arguments.
	 *
	 * @return string
	 */
	$output = apply_filters( 'mt_datepicker_html', $output, $args );

	return $output;
}

add_action( 'wp_ajax_delete_ticket', 'mt_ajax_delete_ticket' );
/**
 * Delete a single occurrence of an event from the event manager.
 */
function mt_ajax_delete_ticket() {
	if ( current_user_can( 'mt-view-reports' ) ) {
		$event_id   = (int) $_REQUEST['event_id'];
		$payment_id = (int) $_REQUEST['payment_id'];
		$ticket     = sanitize_text_field( $_REQUEST['ticket'] );

		if ( ! check_ajax_referer( 'mt-move-ticket', 'security', false ) ) {
			wp_send_json(
				array(
					'success'  => 0,
					'response' => __( 'Invalid Security Check', 'my-tickets' ),
				)
			);
		}

		$ticket_data = get_post_meta( $event_id, '_' . $ticket, true );
		$removed     = mt_remove_ticket( $event_id, $ticket, $ticket_data, $payment_id );
		if ( $removed ) {
			$tickets = get_post_meta( $payment_id, '_tickets', true );
			foreach ( $tickets as $key => $tick ) {
				if ( $tick === $ticket ) {
					unset( $tickets[ $key ] );
				}
			}
			update_post_meta( $payment_id, '_tickets', $tickets );
			wp_send_json(
				array(
					'success'  => 1,
					'response' => esc_html( __( 'Ticket permanently deleted.', 'my-tickets' ) ),
					'result'   => $removed,
				)
			);
		} else {
			wp_send_json(
				array(
					'success'  => 0,
					'response' => esc_html( __( 'Ticket could not be deleted.', 'my-tickets' ) ),
					'result'   => $removed,
				)
			);
		}
	} else {
		wp_send_json(
			array(
				'success'  => 0,
				'response' => esc_html__( 'You are not authorized to perform this action', 'my-tickets' ),
			)
		);
	}
}

add_action( 'wp_ajax_move_ticket', 'mt_ajax_move_ticket' );
/**
 * Delete a single occurrence of an event from the event manager.
 */
function mt_ajax_move_ticket() {
	if ( current_user_can( 'mt-view-reports' ) ) {
		$event_id   = (int) $_REQUEST['event_id'];
		$target     = (int) $_REQUEST['target'];
		$type       = sanitize_text_field( $_REQUEST['type'] );
		$payment_id = (int) $_REQUEST['payment_id'];
		$ticket     = sanitize_text_field( $_REQUEST['ticket'] );

		if ( ! check_ajax_referer( 'mt-move-ticket', 'security', false ) ) {
			wp_send_json(
				array(
					'success'  => 0,
					'response' => __( 'Invalid Security Check', 'my-tickets' ),
				)
			);
		}

		if ( $event_id === $target ) {
			wp_send_json(
				array(
					'success'  => 0,
					'response' => __( 'The new event provided is the same as the current event.', 'my-tickets' ),
				)
			);
		}

		if ( ! $event_id || ! ( $target || $type ) || ! $ticket ) {
			wp_send_json(
				array(
					'success'  => 0,
					'response' => __( 'Please provide an ID for a post configured to sell tickets.', 'my-tickets' ),
				)
			);
		}

		// If 'none', this is not a type change.
		if ( $type && 'none' !== $type ) {
			$result = mt_change_ticket_type( $payment_id, $event_id, $ticket, $type );
			wp_send_json(
				array(
					'success'  => $result['result'],
					// translators: new type of ticket.
					'response' => esc_html( sprintf( __( 'Ticket changed to %s', 'my-tickets' ), $type ) ),
					'result'   => $result,
				)
			);
		} else {
			$result  = mt_move_ticket( $payment_id, $event_id, $target, $ticket );
			$new     = get_the_title( $target );
			$added   = $result['added'];
			$removed = $result['removed'];
			$success = ( $added && $removed ) ? 1 : 0;
			if ( $success ) {
				wp_send_json(
					array(
						'success'  => $success,
						// translators: Title of new event for ticket.
						'response' => esc_html( sprintf( __( 'Ticket moved to %s', 'my-tickets' ), $new ) ),
						'result'   => $result,
					)
				);
			} else {
				$message = ( ! $added ) ? __( 'Unable to add ticket to the new event.', 'my-tickets' ) : __( 'Ticket was not moved successfully.', 'my-tickets' );
				wp_send_json(
					array(
						'success'  => $success,
						'response' => esc_html( $message ),
						'result'   => $result,
					)
				);
			}
		}
	} else {
		wp_send_json(
			array(
				'success'  => 0,
				'response' => esc_html__( 'You are not authorized to perform this action', 'my-tickets' ),
			)
		);
	}
}

add_action( 'wp_ajax_mt_post_lookup', 'mt_post_lookup' );
/**
 * AJAX post lookup.
 */
function mt_post_lookup() {
	if ( current_user_can( 'manage_options' ) && check_ajax_referer( 'mt-post-lookup', 'security' ) ) {
		if ( isset( $_REQUEST['term'] ) ) {
			$posts       = get_posts(
				array(
					's'         => sanitize_text_field( $_REQUEST['term'] ),
					'post_type' => array( 'post', 'page' ),
				)
			);
			$suggestions = array();
			foreach ( $posts as $p ) {
				setup_postdata( $p );
				$suggestion          = array();
				$suggestion['value'] = esc_html( $p->post_title );
				$suggestion['id']    = $p->ID;
				$suggestions[]       = $suggestion;
			}

			$callback = isset( $_GET['callback'] ) ? sanitize_text_field( $_GET['callback'] ) : '';
			echo esc_html( $callback ) . '(' . wp_json_encode( $suggestions ) . ')';
			exit;
		}
	}
}


add_action( 'wp_ajax_mt_event_lookup', 'mt_event_lookup' );
/**
 * AJAX event lookup.
 */
function mt_event_lookup() {
	if ( current_user_can( 'manage_options' ) && check_ajax_referer( 'mt-event-lookup', 'security' ) ) {
		$options    = mt_get_settings();
		$post_types = $options['mt_post_types'];
		if ( isset( $_REQUEST['term'] ) ) {
			$posts       = get_posts(
				array(
					's'         => sanitize_text_field( $_REQUEST['term'] ),
					'post_type' => $post_types,
				)
			);
			$suggestions = array();
			foreach ( $posts as $p ) {
				setup_postdata( $p );
				$suggestion          = array();
				$suggestion['value'] = esc_html( $p->post_title );
				$suggestion['id']    = $p->ID;
				$suggestions[]       = $suggestion;
			}

			$callback = isset( $_GET['callback'] ) ? sanitize_text_field( $_GET['callback'] ) : '';
			echo esc_html( $callback ) . '(' . wp_json_encode( $suggestions ) . ')';
			exit;
		}
	}
}
