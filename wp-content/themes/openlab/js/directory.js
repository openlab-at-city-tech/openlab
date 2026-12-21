(function( $ ) {
	$( document ).ready( function() {
		if ( ! $( '.openlab-search-results' ).length ) {
			return;
		}

		var disabledByType = window.OLDirectory.groupTypeDisabledFilters;
		var filterIds = new Set( Object.values( disabledByType ).flat() );

		// The sidebar and drawer each have their own group type selections.
		$( '.group-type-checkbox' ).closest( 'form' ).each( function() {
			var $form = $( this );
			var $groupTypes = $form.find( '.group-type-checkbox' );

			var $filters = $form.find( '.sidebar-filter input[type="checkbox"], .styled-select select' );

			function updateFilterStates() {
				var $checked = $groupTypes.filter( ':checked' );
				var activeCheckboxes = ( $checked.length ? $checked : $groupTypes ).get();

				$filters.each( function() {
					var filterId = this.id.replace( /^drawer-/, '' );

					// Leave controls managed by the academic unit filters alone.
					if ( ! filterIds.has( filterId ) ) {
						return;
					}

					// Disable a filter only when every selected group type excludes it.
					var disabled = activeCheckboxes.every( function( checkbox ) {
						var excluded = disabledByType[ checkbox.value ] || [];
						return excluded.includes( filterId );
					} );

					$( this ).prop( 'disabled', disabled ).toggleClass( 'disabled-checkbox', disabled );
					$( this.labels ).toggleClass( 'disabled-label', disabled );
				} );
			}

			$groupTypes.on( 'change', updateFilterStates );
			updateFilterStates();
		} );
	} );
}( jQuery ));
