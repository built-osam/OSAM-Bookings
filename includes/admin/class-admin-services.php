<?php
/**
 * Services admin.
 *
 * @package OSAM_Bookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * List / edit services.
 */
class OSB_Admin_Services {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_osb_save_service', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_osb_delete_service', array( __CLASS__, 'delete' ) );
		add_action( 'admin_post_osb_service_times', array( __CLASS__, 'save_times' ) );
		add_action( 'wp_ajax_osb_sort', array( __CLASS__, 'sort' ) );
	}

	/**
	 * Router.
	 */
	public static function page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$action = isset( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : '';
		$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		// phpcs:enable
		if ( 'edit' === $action || 'new' === $action ) {
			self::edit( $id );
		} else {
			self::listing();
		}
	}

	/**
	 * List.
	 */
	private static function listing() {
		$services = OSB_DB::services();
		$solo     = OSB_DB::is_solo();
		OSB_Admin::open(
			__( 'Services', 'osam-bookings' ),
			array(
				'subtitle' => __( 'Appointments and classes customers can book. Drag to change the order they appear in.', 'osam-bookings' ),
				'actions'  => array_merge( OSB_Admin_Import::actions( 'services' ), array( array( __( 'Add service', 'osam-bookings' ), admin_url( 'admin.php?page=osb-services&action=new' ), 'primary', 'dashicons-plus-alt2' ) ) ),
			)
		);
		if ( ! $services ) {
			OSB_Admin::empty_state( 'dashicons-clipboard', __( 'No services yet', 'osam-bookings' ), __( 'Add what you offer — e.g. “60 minute massage” or “Group pilates class”.', 'osam-bookings' ), array( __( 'Add your first service', 'osam-bookings' ), admin_url( 'admin.php?page=osb-services&action=new' ) ) );
			OSB_Admin::close();
			return;
		}
		?>
		<div class="osb-card osb-card--table">
			<table class="osb-table osb-table--click osb-sortable" data-table="services">
				<thead><tr>
					<th class="osb-col-handle"></th>
					<th><?php esc_html_e( 'Service', 'osam-bookings' ); ?></th>
					<th><?php esc_html_e( 'Duration', 'osam-bookings' ); ?></th>
					<th><?php esc_html_e( 'Price', 'osam-bookings' ); ?></th>
					<?php if ( ! $solo ) : ?><th><?php esc_html_e( 'Provided by', 'osam-bookings' ); ?></th><?php endif; ?>
					<th><?php esc_html_e( 'Status', 'osam-bookings' ); ?></th>
					<th class="osb-col-actions"></th>
				</tr></thead>
				<tbody>
				<?php
				foreach ( $services as $s ) :
					$edit  = admin_url( 'admin.php?page=osb-services&action=edit&id=' . $s->id );
					$del   = wp_nonce_url( admin_url( 'admin-post.php?action=osb_delete_service&id=' . $s->id ), 'osb_delete_service_' . $s->id );
					$staff = OSB_DB::raw_service_staff_ids( $s->id );
					$img   = $s->image_id ? wp_get_attachment_image_url( $s->image_id, 'thumbnail' ) : '';
					?>
					<tr data-id="<?php echo (int) $s->id; ?>" data-href="<?php echo esc_url( $edit ); ?>">
						<td class="osb-col-handle osb-handle" title="<?php esc_attr_e( 'Drag to reorder', 'osam-bookings' ); ?>"><span class="dashicons dashicons-menu"></span></td>
						<td>
							<div class="osb-item">
								<?php if ( $img ) : ?><img class="osb-thumb" src="<?php echo esc_url( $img ); ?>" alt=""><?php else : ?><span class="osb-thumb" style="background:<?php echo esc_attr( $s->color ); ?>"></span><?php endif; ?>
								<span><a class="osb-rowlink" href="<?php echo esc_url( $edit ); ?>"><strong><?php echo esc_html( $s->name ); ?></strong></a>
								<small><?php echo esc_html( $s->category ? $s->category : '' ); ?><?php echo $s->capacity > 1 ? esc_html( ( $s->category ? ' · ' : '' ) . sprintf( /* translators: %d places */ __( 'Group · %d places', 'osam-bookings' ), $s->capacity ) ) : ''; ?></small></span>
							</div>
						</td>
						<td><?php echo esc_html( OSB_Availability::is_whole_day( $s ) ? __( 'Whole day', 'osam-bookings' ) : self::duration_label( (int) $s->duration ) ); ?></td>
						<td><?php echo $s->price > 0 ? esc_html( OSB_Settings::money( $s->price ) ) : '<span class="osb-pill osb-pill--neutral">' . esc_html__( 'Free', 'osam-bookings' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						<?php if ( ! $solo ) : ?>
						<td>
							<?php if ( ! $staff ) : ?>
								<span class="osb-pill osb-pill--warn"><?php esc_html_e( 'Nobody — not bookable', 'osam-bookings' ); ?></span>
							<?php else : ?>
								<span class="osb-avatars">
								<?php
								foreach ( array_slice( $staff, 0, 4 ) as $sid ) {
									$st = OSB_DB::get( 'staff', $sid );
									if ( $st ) {
										echo OSB_Admin::avatar( $st->name, $st->image_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									}
								}
								echo count( $staff ) > 4 ? '<span class="osb-avatar osb-avatar--more">+' . ( count( $staff ) - 4 ) . '</span>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								?>
								</span>
							<?php endif; ?>
						</td>
						<?php endif; ?>
						<td><?php echo 'active' === $s->status ? '<span class="osb-pill osb-pill--confirmed">' . esc_html__( 'Bookable', 'osam-bookings' ) . '</span>' : '<span class="osb-pill osb-pill--neutral">' . esc_html__( 'Hidden', 'osam-bookings' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						<td class="osb-col-actions">
							<button type="button" class="osb-iconbtn osb-copy" data-copy='[osam_booking service="<?php echo (int) $s->id; ?>"]' title="<?php esc_attr_e( 'Copy shortcode', 'osam-bookings' ); ?>"><span class="dashicons dashicons-shortcode"></span></button>
							<a class="osb-iconbtn" href="<?php echo esc_url( $edit ); ?>" title="<?php esc_attr_e( 'Edit', 'osam-bookings' ); ?>"><span class="dashicons dashicons-edit"></span></a>
							<a class="osb-iconbtn osb-iconbtn--danger osb-delete" href="<?php echo esc_url( $del ); ?>" title="<?php esc_attr_e( 'Delete', 'osam-bookings' ); ?>"><span class="dashicons dashicons-trash"></span></a>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
		OSB_Admin::close();
	}

	/**
	 * "1 hr 30 min".
	 *
	 * @param int $min Minutes.
	 * @return string
	 */
	public static function duration_label( $min ) {
		$h = intdiv( $min, 60 );
		$m = $min % 60;
		/* translators: 1: hours 2: minutes */
		return $h ? ( $m ? sprintf( __( '%1$d hr %2$d min', 'osam-bookings' ), $h, $m ) : sprintf( _n( '%d hr', '%d hrs', $h, 'osam-bookings' ), $h ) ) : sprintf( __( '%d min', 'osam-bookings' ), $m );
	}

	/**
	 * Edit form.
	 *
	 * @param int $id Service id.
	 */
	private static function edit( $id ) {
		$s = $id ? OSB_DB::get( 'services', $id ) : null;
		if ( ! $s ) {
			$s = (object) array(
				'id'              => 0,
				'name'            => '',
				'description'     => '',
				'category'        => '',
				'duration'        => 60,
				'price'           => '0.00',
				'capacity'        => 1,
				'whole_day'       => 0,
				'max_per_booking' => 0,
				'buffer_before'   => 0,
				'buffer_after'    => 0,
				'color'           => '#0273b0',
				'image_id'        => 0,
				'payment_methods' => '',
				'online_mode'     => '',
				'online_url'      => '',
				'status'          => 'active',
			);
		}
		$solo     = OSB_DB::is_solo();
		$assigned = $s->id ? OSB_DB::service_staff_prices( $s->id ) : array();
		$staff    = OSB_DB::staff();
		$cats     = array_unique( array_filter( wp_list_pluck( OSB_DB::services(), 'category' ) ) );

		OSB_Admin::open(
			$s->id ? $s->name : __( 'New service', 'osam-bookings' ),
			array(
				'back'       => admin_url( 'admin.php?page=osb-services' ),
				'back_label' => __( 'Services', 'osam-bookings' ),
			)
		);
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="osb-form">
			<?php wp_nonce_field( 'osb_save_service' ); ?>
			<input type="hidden" name="action" value="osb_save_service">
			<input type="hidden" name="id" value="<?php echo (int) $s->id; ?>">

			<div class="osb-section">
				<div class="osb-section__intro"><h2><?php esc_html_e( 'Basics', 'osam-bookings' ); ?></h2><p><?php esc_html_e( 'What customers see when they choose a service.', 'osam-bookings' ); ?></p></div>
				<div class="osb-card">
					<div class="osb-field"><label for="osb_name"><?php esc_html_e( 'Name', 'osam-bookings' ); ?> <span class="osb-req">*</span></label><input type="text" id="osb_name" name="name" value="<?php echo esc_attr( $s->name ); ?>" required placeholder="<?php esc_attr_e( 'e.g. Deep tissue massage', 'osam-bookings' ); ?>"></div>
					<div class="osb-field"><label><?php esc_html_e( 'Description', 'osam-bookings' ); ?></label><?php OSB_Admin::input( 'description', $s->description, 'editor' ); ?></div>
					<div class="osb-fieldgrid">
						<div class="osb-field osb-field--half"><label for="osb_category"><?php esc_html_e( 'Category', 'osam-bookings' ); ?></label><input type="text" id="osb_category" name="category" value="<?php echo esc_attr( $s->category ); ?>" list="osb-cats" placeholder="<?php esc_attr_e( 'Optional', 'osam-bookings' ); ?>"><datalist id="osb-cats"><?php foreach ( $cats as $c ) : ?><option value="<?php echo esc_attr( $c ); ?>"><?php endforeach; ?></datalist></div>
						<div class="osb-field osb-field--half"><label><?php esc_html_e( 'Colour', 'osam-bookings' ); ?></label><?php OSB_Admin::input( 'color', $s->color, 'color' ); ?></div>
					</div>
					<div class="osb-field"><label><?php esc_html_e( 'Image', 'osam-bookings' ); ?></label><?php OSB_Admin::input( 'image_id', $s->image_id, 'image' ); ?></div>
				</div>
			</div>

			<div class="osb-section">
				<div class="osb-section__intro"><h2><?php esc_html_e( 'Time & price', 'osam-bookings' ); ?></h2><p><?php esc_html_e( 'Buffers block time either side for setup, cleaning or travel — customers don’t see them.', 'osam-bookings' ); ?></p></div>
				<div class="osb-card">
					<label class="osb-switch"><input type="checkbox" name="whole_day" value="1" <?php checked( ! empty( $s->whole_day ) ); ?> onchange="document.getElementById('osb_dur_field').hidden=this.checked;document.getElementById('osb_slotmode').hidden=this.checked"><span></span><?php esc_html_e( 'Whole day — customers pick a date, not a time', 'osam-bookings' ); ?></label>
					<p class="osb-help"><?php esc_html_e( 'For collections, deliveries and drop-offs. The booking runs for the working hours of whoever provides it, and “Places” below is the limit for the day. It fills that person’s diary, so if they also take timed appointments, give this service its own staff member.', 'osam-bookings' ); ?></p>
					<div class="osb-fieldgrid">
						<div class="osb-field osb-field--third" id="osb_dur_field" <?php echo empty( $s->whole_day ) ? '' : 'hidden'; ?>><label for="osb_duration"><?php esc_html_e( 'Duration', 'osam-bookings' ); ?></label><div class="osb-affix"><input type="number" id="osb_duration" name="duration" min="5" step="5" value="<?php echo (int) $s->duration; ?>"><span><?php esc_html_e( 'min', 'osam-bookings' ); ?></span></div>
							<div class="osb-quickpick" data-target="osb_duration"><button type="button" data-v="30">30m</button><button type="button" data-v="45">45m</button><button type="button" data-v="60">1h</button><button type="button" data-v="90">1½h</button><button type="button" data-v="120">2h</button></div></div>
						<div class="osb-field osb-field--third"><label for="osb_price"><?php esc_html_e( 'Price', 'osam-bookings' ); ?></label><div class="osb-affix osb-affix--pre"><span><?php echo esc_html( trim( OSB_Settings::currencies()[ OSB_Settings::get( 'currency' ) ] ?? OSB_Settings::get( 'currency' ) ) ); ?></span><input type="number" id="osb_price" name="price" min="0" step="0.01" value="<?php echo esc_attr( $s->price ); ?>"></div><p class="osb-help"><?php esc_html_e( '0 = free, no payment step.', 'osam-bookings' ); ?></p></div>
						<div class="osb-field osb-field--third"><label for="osb_capacity"><?php esc_html_e( 'Places per slot (or per day)', 'osam-bookings' ); ?></label><input type="number" id="osb_capacity" name="capacity" min="1" value="<?php echo (int) $s->capacity; ?>"><p class="osb-help"><?php esc_html_e( '1 = one-to-one. More = group class.', 'osam-bookings' ); ?></p></div>
						<div class="osb-field osb-field--third"><label for="osb_maxpb"><?php esc_html_e( 'Most places per booking', 'osam-bookings' ); ?></label><input type="number" id="osb_maxpb" name="max_per_booking" min="0" value="<?php echo isset( $s->max_per_booking ) ? (int) $s->max_per_booking : 0; ?>"><p class="osb-help"><?php esc_html_e( '0 = no limit. 1 = one place per customer, with no “Places” question.', 'osam-bookings' ); ?></p></div>
						<div class="osb-field osb-field--third"><label for="osb_bb"><?php esc_html_e( 'Buffer before', 'osam-bookings' ); ?></label><div class="osb-affix"><input type="number" id="osb_bb" name="buffer_before" min="0" step="5" value="<?php echo (int) $s->buffer_before; ?>"><span><?php esc_html_e( 'min', 'osam-bookings' ); ?></span></div></div>
						<div class="osb-field osb-field--third"><label for="osb_ba"><?php esc_html_e( 'Buffer after', 'osam-bookings' ); ?></label><div class="osb-affix"><input type="number" id="osb_ba" name="buffer_after" min="0" step="5" value="<?php echo (int) $s->buffer_after; ?>"><span><?php esc_html_e( 'min', 'osam-bookings' ); ?></span></div></div>
					</div>
				</div>
			</div>

			<?php if ( ! $solo ) : ?>
			<div class="osb-section">
				<div class="osb-section__intro"><h2><?php esc_html_e( 'Who provides it', 'osam-bookings' ); ?></h2><p><?php esc_html_e( 'Tick everyone who can deliver this service. Set a different price per person if needed (e.g. senior stylist).', 'osam-bookings' ); ?></p></div>
				<div class="osb-card">
					<?php if ( ! $staff ) : ?>
						<p><?php printf( wp_kses_post( __( 'Add <a href="%s">staff members</a> first.', 'osam-bookings' ) ), esc_url( admin_url( 'admin.php?page=osb-staff&action=new' ) ) ); ?></p>
					<?php else : ?>
						<div class="osb-assign">
						<?php foreach ( $staff as $st ) : ?>
							<label class="osb-assign__row">
								<input type="checkbox" name="staff[<?php echo (int) $st->id; ?>][on]" value="1" <?php checked( array_key_exists( (int) $st->id, $assigned ) ); ?>>
								<?php echo OSB_Admin::avatar( $st->name, $st->image_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<span class="osb-assign__name"><?php echo esc_html( $st->name ); ?><?php echo 'active' !== $st->status ? ' <em>(' . esc_html__( 'inactive', 'osam-bookings' ) . ')</em>' : ''; ?></span>
								<span class="osb-affix osb-affix--pre osb-affix--sm"><span><?php echo esc_html( trim( OSB_Settings::currencies()[ OSB_Settings::get( 'currency' ) ] ?? '' ) ); ?></span><input type="number" step="0.01" min="0" name="staff[<?php echo (int) $st->id; ?>][price]" value="<?php echo isset( $assigned[ (int) $st->id ] ) && null !== $assigned[ (int) $st->id ] ? esc_attr( $assigned[ (int) $st->id ] ) : ''; ?>" placeholder="<?php echo esc_attr( $s->price ); ?>" aria-label="<?php esc_attr_e( 'Price override', 'osam-bookings' ); ?>"></span>
							</label>
						<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			</div>
			<?php endif; ?>

			<div class="osb-section">
				<div class="osb-section__intro"><h2><?php esc_html_e( 'Availability & payment', 'osam-bookings' ); ?></h2><p><?php esc_html_e( 'Hidden services can still be booked by you from the admin.', 'osam-bookings' ); ?></p></div>
				<div class="osb-card">
					<label class="osb-switch"><input type="hidden" name="status" value="hidden"><input type="checkbox" name="status" value="active" <?php checked( 'active', $s->status ); ?>><span></span><?php esc_html_e( 'Customers can book this online', 'osam-bookings' ); ?></label>
					<?php $mode = isset( $s->slot_mode ) && 'chosen' === $s->slot_mode ? 'chosen' : ''; ?>
					<fieldset class="osb-field osb-slotmode" id="osb_slotmode" <?php echo empty( $s->whole_day ) ? '' : 'hidden'; ?>>
						<legend><?php esc_html_e( 'When can customers book it?', 'osam-bookings' ); ?></legend>
						<label class="osb-radio"><input type="radio" name="slot_mode" value="" <?php checked( '', $mode ); ?>> <span><strong><?php esc_html_e( 'Any free time in working hours', 'osam-bookings' ); ?></strong><br><small><?php esc_html_e( 'The usual way: every gap in the diary that fits is offered.', 'osam-bookings' ); ?></small></span></label>
						<label class="osb-radio"><input type="radio" name="slot_mode" value="chosen" <?php checked( 'chosen', $mode ); ?>> <span><strong><?php esc_html_e( 'Only the times I choose', 'osam-bookings' ); ?></strong><br><small><?php esc_html_e( 'Pick the exact start times on a calendar, e.g. to fill quiet days. Nothing else is offered for this service.', 'osam-bookings' ); ?></small></span></label>
						<?php if ( 'chosen' === $mode && $s->id ) : ?>
							<p class="osb-help"><a href="#osb-times"><?php esc_html_e( 'Choose the times below ↓', 'osam-bookings' ); ?></a></p>
						<?php else : ?>
							<p class="osb-help osb-slotmode__hint" hidden><?php esc_html_e( 'Save the service, then pick the times underneath.', 'osam-bookings' ); ?></p>
						<?php endif; ?>
					</fieldset>
					<div class="osb-field"><label><?php esc_html_e( 'Payment methods offered', 'osam-bookings' ); ?></label><?php OSB_Admin::methods_checkboxes( $s->payment_methods ); ?></div>
					<?php OSB_Deposits::item_fields( $s ); ?>
				</div>
			</div>

			<?php OSB_Meetings::editor_section( 'service', $s ); ?>

			<div class="osb-savebar">
				<?php if ( $s->id ) : ?><button type="button" class="osb-btn osb-btn--ghost osb-copy" data-copy='[osam_booking service="<?php echo (int) $s->id; ?>"]'><span class="dashicons dashicons-shortcode"></span><?php esc_html_e( 'Copy shortcode', 'osam-bookings' ); ?></button><?php endif; ?>
				<button class="osb-btn osb-btn--primary"><?php echo $s->id ? esc_html__( 'Save service', 'osam-bookings' ) : esc_html__( 'Add service', 'osam-bookings' ); ?></button>
			</div>
		</form>
		<?php
		if ( $s->id && OSB_Availability::uses_chosen_times( $s ) ) {
			self::times_section( $s );
		}
		OSB_Admin::close();
	}

	/**
	 * Save handler.
	 */
	public static function save() {
		OSB_Admin::verify( 'osb_save_service' );
		$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$id   = isset( $post['id'] ) ? absint( $post['id'] ) : 0;
		$col  = sanitize_hex_color( isset( $post['color'] ) ? $post['color'] : '' );
		$data = array(
			'name'            => sanitize_text_field( isset( $post['name'] ) ? $post['name'] : '' ),
			'description'     => wp_kses_post( isset( $post['description'] ) ? $post['description'] : '' ),
			'category'        => sanitize_text_field( isset( $post['category'] ) ? $post['category'] : '' ),
			'duration'        => max( 5, absint( isset( $post['duration'] ) ? $post['duration'] : 60 ) ),
			'price'           => max( 0, (float) ( isset( $post['price'] ) ? $post['price'] : 0 ) ),
			'capacity'        => max( 1, absint( isset( $post['capacity'] ) ? $post['capacity'] : 1 ) ),
			'whole_day'       => empty( $post['whole_day'] ) ? 0 : 1,
			'slot_mode'       => isset( $post['slot_mode'] ) && 'chosen' === $post['slot_mode'] ? 'chosen' : '',
			'max_per_booking' => absint( isset( $post['max_per_booking'] ) ? $post['max_per_booking'] : 0 ),
			'buffer_before'   => absint( isset( $post['buffer_before'] ) ? $post['buffer_before'] : 0 ),
			'buffer_after'    => absint( isset( $post['buffer_after'] ) ? $post['buffer_after'] : 0 ),
			'color'           => $col ? $col : '#0273b0',
			'image_id'        => absint( isset( $post['image_id'] ) ? $post['image_id'] : 0 ),
			'payment_methods' => implode( ',', array_map( 'sanitize_key', (array) ( isset( $post['payment_methods'] ) ? $post['payment_methods'] : array() ) ) ),
			'status'          => isset( $post['status'] ) && 'active' === $post['status'] ? 'active' : 'hidden',
		);
		$data = array_merge( $data, OSB_Meetings::from_post( $post, 'service' ), OSB_Deposits::from_post( $post ) );

		if ( '' === $data['name'] ) {
			OSB_Admin::flash_error( __( 'Please give the service a name.', 'osam-bookings' ) );
			wp_safe_redirect( wp_get_referer() );
			exit;
		}

		if ( $id ) {
			OSB_DB::update( 'services', $id, $data );
		} else {
			$data['created_at'] = current_time( 'mysql' );
			$id                 = OSB_DB::insert( 'services', $data );
		}

		if ( OSB_DB::is_solo() ) {
			// Keep the owner assigned so switching to team mode later just works.
			if ( ! OSB_DB::raw_service_staff_ids( $id ) ) {
				OSB_DB::set_service_staff( $id, array( OSB_DB::solo_staff_id() => '' ) );
			}
		} else {
			$staff = array();
			foreach ( (array) ( isset( $post['staff'] ) ? $post['staff'] : array() ) as $staff_id => $row ) {
				if ( ! empty( $row['on'] ) ) {
					$staff[ absint( $staff_id ) ] = isset( $row['price'] ) && '' !== $row['price'] ? (float) $row['price'] : '';
				}
			}
			OSB_DB::set_service_staff( $id, $staff );
		}
		OSB_Availability::bust_cache();
		do_action( 'osb_service_saved', $id, $data );

		OSB_Admin::redirect( admin_url( 'admin.php?page=osb-services&action=edit&id=' . $id . ( 'chosen' === $data['slot_mode'] ? '#osb-times' : '' ) ) );
	}

	/**
	 * Start times shown as rows in the "times customers can book" grid: every half hour from
	 * 7am to 7pm (every quarter hour for services shorter than half an hour).
	 *
	 * @param object $s Service row.
	 * @return string[] 'H:i'
	 */
	public static function grid_times( $s ) {
		$step = (int) $s->duration < 30 ? 15 : 30;
		/**
		 * First and last start time, and the step in minutes, for the chosen-times grid.
		 *
		 * @param array  $range [ 'H:i', 'H:i', int minutes ].
		 * @param object $s     Service.
		 */
		$range = apply_filters( 'osb_chosen_times_range', array( '07:00', '19:00', $step ), $s );
		$first = $range[0];
		$last  = $range[1];
		$step  = max( 5, (int) ( isset( $range[2] ) ? $range[2] : $step ) );
		$out = array();
		for ( $t = strtotime( '2000-01-01 ' . $first ); $t <= strtotime( '2000-01-01 ' . $last ); $t += $step * 60 ) {
			$out[] = gmdate( 'H:i', $t );
		}
		return $out;
	}

	/**
	 * "Times customers can book" for a service set to "Only the times I choose": a week of tick
	 * boxes (one per start time), with a summary of every time still ahead.
	 *
	 * @param object $s Service row.
	 */
	private static function times_section( $s ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$solo  = OSB_DB::is_solo();
		$who   = $solo ? 0 : ( isset( $_GET['who'] ) ? absint( $_GET['who'] ) : 0 );
		$today = current_time( 'Y-m-d' );
		$week  = isset( $_GET['week'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', sanitize_text_field( wp_unslash( $_GET['week'] ) ) ) ? sanitize_text_field( wp_unslash( $_GET['week'] ) ) : $today;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$mon   = gmdate( 'Y-m-d', strtotime( $week . ' -' . ( (int) gmdate( 'N', strtotime( $week ) ) - 1 ) . ' days' ) );
		$days  = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$days[] = gmdate( 'Y-m-d', strtotime( $mon . ' +' . $i . ' days' ) );
		}
		$now      = current_time( 'Y-m-d H:i' );
		$times    = self::grid_times( $s );
		$chosen   = array();
		$upcoming = OSB_Availability::upcoming_chosen( $s->id );
		foreach ( OSB_Availability::chosen_slots( $s->id ) as $c ) {
			if ( $c['staff_id'] === $who ) {
				$chosen[ substr( $c['start_at'], 0, 16 ) ] = true;
				// A time off the usual grid still gets a row, so saving the week doesn't drop it.
				if ( substr( $c['start_at'], 0, 10 ) >= $mon && substr( $c['start_at'], 0, 10 ) <= end( $days ) ) {
					$times[] = substr( $c['start_at'], 11, 5 );
				}
			}
		}
		$times = array_values( array_unique( $times ) );
		sort( $times );
		// Bookings already made for this service this week (shown, and kept even if a time is unticked).
		$booked = array();
		list( $rows ) = OSB_DB::query_bookings(
			array(
				'service_id' => $s->id,
				'from'       => $mon,
				'to'         => end( $days ),
				'per_page'   => 500,
			)
		);
		foreach ( (array) $rows as $b ) {
			if ( in_array( $b->status, OSB_DB::blocking_statuses(), true ) ) {
				$booked[ substr( $b->start_at, 0, 16 ) ] = true;
			}
		}
		$staff    = $solo ? array() : OSB_DB::staff_for_service( $s->id );
		$base     = admin_url( 'admin.php?page=osb-services&action=edit&id=' . (int) $s->id );
		$week_url = static function ( $date ) use ( $base, $who ) {
			return add_query_arg( array( 'week' => $date, 'who' => $who ), $base ) . '#osb-times';
		};
		$df       = get_option( 'date_format' );
		$tf       = get_option( 'time_format' );
		?>
		<div class="osb-section osb-section--wide osb-times-section" id="osb-times">
			<div class="osb-section__intro">
				<h2><?php esc_html_e( 'Times customers can book', 'osam-bookings' ); ?></h2>
				<p><?php esc_html_e( 'Tick the start times you’re free for this service, then save. Only these times are offered online, and each one disappears once it’s booked or something else fills that time in the diary.', 'osam-bookings' ); ?></p>
				<p><?php esc_html_e( 'Working hours and days off don’t apply to these times. Your minimum notice still does.', 'osam-bookings' ); ?></p>
			</div>
			<div class="osb-card">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="osb-times">
					<?php wp_nonce_field( 'osb_service_times_' . (int) $s->id ); ?>
					<input type="hidden" name="action" value="osb_service_times">
					<input type="hidden" name="id" value="<?php echo (int) $s->id; ?>">
					<input type="hidden" name="week" value="<?php echo esc_attr( $mon ); ?>">
					<input type="hidden" name="who" value="<?php echo (int) $who; ?>">

					<div class="osb-times__bar">
						<a class="osb-btn osb-btn--ghost" href="<?php echo esc_url( $week_url( gmdate( 'Y-m-d', strtotime( $mon . ' -7 days' ) ) ) ); ?>" aria-label="<?php esc_attr_e( 'Previous week', 'osam-bookings' ); ?>">‹</a>
						<strong class="osb-times__week"><?php echo esc_html( wp_date( $df, strtotime( $mon . ' 12:00:00' ) ) . ' – ' . wp_date( $df, strtotime( end( $days ) . ' 12:00:00' ) ) ); ?></strong>
						<a class="osb-btn osb-btn--ghost" href="<?php echo esc_url( $week_url( gmdate( 'Y-m-d', strtotime( $mon . ' +7 days' ) ) ) ); ?>" aria-label="<?php esc_attr_e( 'Next week', 'osam-bookings' ); ?>">›</a>
						<?php if ( $mon > $today ) : ?><a class="osb-times__today" href="<?php echo esc_url( $week_url( $today ) ); ?>"><?php esc_html_e( 'This week', 'osam-bookings' ); ?></a><?php endif; ?>
						<?php if ( $staff ) : ?>
							<label class="osb-times__who"><?php esc_html_e( 'For', 'osam-bookings' ); ?>
								<select onchange="location.href=this.value">
									<option value="<?php echo esc_url( add_query_arg( array( 'week' => $mon, 'who' => 0 ), $base ) . '#osb-times' ); ?>"<?php selected( 0, $who ); ?>><?php esc_html_e( 'Anyone who provides it', 'osam-bookings' ); ?></option>
									<?php foreach ( $staff as $st ) : ?>
										<option value="<?php echo esc_url( add_query_arg( array( 'week' => $mon, 'who' => (int) $st->id ), $base ) . '#osb-times' ); ?>"<?php selected( (int) $st->id, $who ); ?>><?php echo esc_html( $st->name ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
						<?php endif; ?>
					</div>

					<div class="osb-times__scroll">
						<table class="osb-times__grid">
							<thead><tr><th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Time', 'osam-bookings' ); ?></span></th>
								<?php foreach ( $days as $d ) : ?>
									<th scope="col" class="<?php echo $d === $today ? 'is-today' : ''; ?>">
										<?php echo esc_html( wp_date( 'D', strtotime( $d . ' 12:00:00' ) ) ); ?><br><span><?php echo esc_html( wp_date( 'j M', strtotime( $d . ' 12:00:00' ) ) ); ?></span>
										<?php if ( $d >= $today ) : ?><br><button type="button" class="osb-times__col" data-day="<?php echo esc_attr( $d ); ?>"><?php esc_html_e( 'All', 'osam-bookings' ); ?></button><?php endif; ?>
									</th>
								<?php endforeach; ?>
							</tr></thead>
							<tbody>
							<?php foreach ( $times as $t ) : ?>
								<tr>
									<th scope="row"><?php echo esc_html( gmdate( $tf, strtotime( '2000-01-01 ' . $t ) ) ); ?></th>
									<?php
									foreach ( $days as $d ) :
										$key  = $d . ' ' . $t;
										$past = $key <= $now;
										$on   = isset( $chosen[ $key ] );
										$bk   = isset( $booked[ $key ] );
										?>
										<td class="<?php echo esc_attr( trim( ( $past ? 'is-past ' : '' ) . ( $bk ? 'is-booked' : '' ) ) ); ?>">
											<?php if ( $bk ) : ?>
												<span class="osb-times__booked" title="<?php esc_attr_e( 'Booked', 'osam-bookings' ); ?>"><?php esc_html_e( 'Booked', 'osam-bookings' ); ?></span>
												<?php if ( $on ) : ?><input type="hidden" name="times[]" value="<?php echo esc_attr( $key ); ?>"><?php endif; ?>
											<?php elseif ( $past ) : ?>
												<?php echo $on ? '<span class="dashicons dashicons-yes" aria-label="' . esc_attr__( 'Chosen', 'osam-bookings' ) . '"></span>' : ''; ?>
											<?php else : ?>
												<label><input type="checkbox" name="times[]" value="<?php echo esc_attr( $key ); ?>" data-day="<?php echo esc_attr( $d ); ?>" <?php checked( $on ); ?>><span class="screen-reader-text"><?php echo esc_html( wp_date( $df, strtotime( $d . ' 12:00:00' ) ) . ' ' . gmdate( $tf, strtotime( '2000-01-01 ' . $t ) ) ); ?></span></label>
											<?php endif; ?>
										</td>
									<?php endforeach; ?>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					</div>

					<div class="osb-times__foot">
						<button class="osb-btn osb-btn--primary"><?php esc_html_e( 'Save times for this week', 'osam-bookings' ); ?></button>
						<label class="osb-times__repeat"><?php esc_html_e( 'and copy them to the next', 'osam-bookings' ); ?>
							<select name="repeat"><?php for ( $w = 0; $w <= 12; $w++ ) : ?><option value="<?php echo (int) $w; ?>"><?php echo 0 === $w ? esc_html__( '0 weeks', 'osam-bookings' ) : esc_html( sprintf( /* translators: %d weeks */ _n( '%d week', '%d weeks', $w, 'osam-bookings' ), $w ) ); ?></option><?php endfor; ?></select>
						</label>
					</div>
				</form>

				<p class="osb-help osb-times__summary">
					<?php
					if ( $upcoming ) {
						$first = $upcoming[0]['start'];
						/* translators: 1: number of times 2: date and time of the next one */
						echo esc_html( sprintf( _n( '%1$d time ahead, the next on %2$s.', '%1$d times ahead, the next on %2$s.', count( $upcoming ), 'osam-bookings' ), count( $upcoming ), date_i18n( $df . ' ' . $tf, $first ) ) );
					} else {
						esc_html_e( 'No times ahead yet, so this service isn’t shown on your booking page.', 'osam-bookings' );
					}
					?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Save the ticked times for one week (and copy them forward if asked).
	 */
	public static function save_times() {
		$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$id   = isset( $post['id'] ) ? absint( $post['id'] ) : 0;
		OSB_Admin::verify( 'osb_service_times_' . $id );
		$s = OSB_DB::get( 'services', $id );
		if ( ! $s ) {
			OSB_Admin::redirect( admin_url( 'admin.php?page=osb-services' ), 'error' );
		}
		$week   = isset( $post['week'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $post['week'] ) ? $post['week'] : current_time( 'Y-m-d' );
		$who    = OSB_DB::is_solo() ? 0 : ( isset( $post['who'] ) ? absint( $post['who'] ) : 0 );
		$repeat = isset( $post['repeat'] ) ? min( 12, absint( $post['repeat'] ) ) : 0;
		$now    = current_time( 'Y-m-d H:i' );
		$ticked = array();
		foreach ( (array) ( isset( $post['times'] ) ? $post['times'] : array() ) as $t ) {
			$t = (string) $t;
			if ( preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $t ) && substr( $t, 0, 10 ) >= $week && substr( $t, 0, 10 ) <= gmdate( 'Y-m-d', strtotime( $week . ' +6 days' ) ) ) {
				$ticked[] = $t;
			}
		}

		for ( $w = 0; $w <= $repeat; $w++ ) {
			$from  = gmdate( 'Y-m-d', strtotime( $week . ' +' . ( 7 * $w ) . ' days' ) );
			$to    = gmdate( 'Y-m-d', strtotime( $from . ' +6 days' ) );
			$want  = array();
			foreach ( $ticked as $t ) {
				$moved = gmdate( 'Y-m-d H:i', strtotime( $t . ':00 +' . ( 7 * $w ) . ' days' ) );
				if ( $moved > $now ) {
					$want[ $moved ] = true;
				}
			}
			// Unticked future times in that week (for this person) go; past ones are left as history.
			$drop = array();
			OSB_Availability::flush();
			foreach ( OSB_Availability::chosen_slots( $id ) as $c ) {
				$k = substr( $c['start_at'], 0, 16 );
				if ( $c['staff_id'] === $who && substr( $k, 0, 10 ) >= $from && substr( $k, 0, 10 ) <= $to && $k > $now && ! isset( $want[ $k ] ) ) {
					$drop[] = $c['id'];
				}
			}
			if ( $drop ) {
				OSB_Availability::remove_chosen( $id, $drop );
			}
			OSB_Availability::add_chosen( $id, array_keys( $want ), $who );
		}
		OSB_Availability::flush();

		OSB_Admin::redirect( add_query_arg( array( 'week' => $week, 'who' => $who ), admin_url( 'admin.php?page=osb-services&action=edit&id=' . $id ) ) . '#osb-times', 'times_saved' );
	}

	/**
	 * Delete handler.
	 */
	public static function delete() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		OSB_Admin::verify( 'osb_delete_service_' . $id );
		list( , $count ) = OSB_DB::query_bookings( array( 'service_id' => $id, 'per_page' => 1 ) );
		if ( $count ) {
			OSB_Admin::redirect( admin_url( 'admin.php?page=osb-services' ), 'has_items' );
		}
		OSB_DB::delete( 'services', $id );
		OSB_DB::set_service_staff( $id, array() );
		OSB_Availability::remove_chosen( $id );
		OSB_Admin::redirect( admin_url( 'admin.php?page=osb-services' ), 'deleted' );
	}

	/**
	 * AJAX drag sort for services/staff.
	 */
	public static function sort() {
		check_ajax_referer( 'wp_rest', 'nonce' );
		if ( ! current_user_can( OSB_Admin::CAP ) ) {
			wp_send_json_error();
		}
		$table = isset( $_POST['table'] ) ? sanitize_key( $_POST['table'] ) : '';
		if ( ! in_array( $table, array( 'services', 'staff' ), true ) ) {
			wp_send_json_error();
		}
		$ids = array_map( 'absint', (array) ( isset( $_POST['ids'] ) ? wp_unslash( $_POST['ids'] ) : array() ) );
		foreach ( $ids as $i => $id ) {
			OSB_DB::update( $table, $id, array( 'sort_order' => $i ) );
		}
		wp_send_json_success();
	}
}
