<?php
$search_value = wp_unslash( openlab_get_current_filter( 'search' ) );
?>

<div class="sidebar-filter sidebar-filter-search">
	<div class="form-group">
		<input aria-label="<?php esc_attr_e( 'Enter keyword', 'openlab-theme' ); ?>" id="<?php echo esc_attr( openlab_directory_filter_id( 'search-terms' ) ); ?>" class="form-control" value="<?php echo esc_attr( $search_value ); ?>" type="text" name="search" placeholder="<?php esc_attr_e( 'Enter keyword', 'openlab-theme' ); ?>" />
	</div>
	<div class="clearfloat"></div>
</div><!-- sidebar-filter-search -->
