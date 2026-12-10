if (window.OpenLab === undefined) {
	var OpenLab = {};
}

var resizeTimer;

OpenLab.utility = (function ($) {

	return {
		newMembers: {},
		newMembersHTML: {},
		protect: 0,
		mapCheck: {},
		uiCheck: {},
		selectDisplay: {},
		fullAcademicUnitOptions: {},
		init: function () {

			OpenLab.utility.adjustLoginBox();
			OpenLab.utility.sliderFocusHandler();
			OpenLab.utility.eventValidation();
			OpenLab.utility.refreshActivity();
			OpenLab.utility.refreshWhatsHappeningAtCityTech();
			OpenLab.utility.initCollapsibleDefinitions();
			OpenLab.utility.loadWhatsHappeningAtCityTech()
			OpenLab.utility.initClickableCards();
			OpenLab.utility.initAvatarUploadCustomizations();
			OpenLab.utility.setUpNav();
			OpenLab.utility.setUpDirectoryToggle();
			OpenLab.utility.accessibilityFixes();

			//EO Calendar JS filtering
			if (typeof wp !== 'undefined' && typeof wp.hooks !== 'undefined') {
				wp.hooks.addFilter( 'eventorganiser.fullcalendar_options', OpenLab.utility.calendarFiltering );
			}

			// Accessibility mods for Settings > Email Notifications
			OpenLab.utility.EmailSettingsA11y();

			// Modify wplink template.
			jQuery('#link-selector #wplink-link-existing-content, #link-selector #search-panel').remove();
			jQuery('#wp-link-wrap').css('height','300px');
			OpenLab.utility.WpLinkA11y();
		},
		detectZoom: function () {

			var zoom   = detectZoom.zoom();
			var device = detectZoom.device();

		},
		adjustLoginBox: function () {
			if ($( '#user-info' )) {

				var userInfo = $( '#user-info' );
				var helpInfo = $( '#login-help' )
				var avatar   = userInfo.find( '.avatar' );
				if (userInfo.height() > avatar.height()) {
					userInfo.addClass( 'multi-line' );
					helpInfo.addClass( 'multi-line' );
				} else {
					userInfo.removeClass( 'multi-line' );
					helpInfo.removeClass( 'multi-line' );
				}

			}
		},
		sliderFocusHandler: function () {

			if ($( '.camera_wrap_sr' ).length) {

				$( '.camera_wrap_sr .camera_content a' ).each(
					function () {

						var thisLink = $( this );
						thisLink.on(
							'focus',
							function () {

								thisLink.closest( '.camera_content' ).addClass( 'focus' );

							}
						);
						thisLink.on(
							'blur',
							function () {

								thisLink.closest( '.camera_content' ).removeClass( 'focus' );

							}
						);

					}
				);

			}

		},
		eventValidation: function () {

			var eventPublish       = $( '.action-events #publish' );
			var groupMetaBox       = $( '#bp_event_organiser_metabox .inside' );
			var eventDetailMetaBox = $( '#eventorganiser_detail .inside' );

			if (eventPublish.length) {

				eventPublish.on(
					'click',
					function (e) {

						//can't submit an event without a group selection
						var groupSelection = $( '#bp_event_organiser_metabox .select2-selection__rendered .select2-selection__choice' );

						if ( ! groupSelection.length) {
							e.preventDefault();

							var message = '<div class="bp-template-notice error">Events must be associated with at least one group.</div>';
							groupMetaBox.prepend( message );
						} else {
							groupMetaBox.find( '.bp-template-notice' ).remove();
						}

						//can't submit an event if the end time is *before* the start time (or vice versa)
						var rawStartTime = eventDetailMetaBox.find( '#eo-start-time' ).val();
						var rawStartDate = eventDetailMetaBox.find( '#eo-start-date' ).val();
						var rawEndTime   = eventDetailMetaBox.find( '#eo-end-time' ).val();
						var rawEndDate   = eventDetailMetaBox.find( '#eo-end-date' ).val();

						var startTime = OpenLab.utility.buildTime( rawStartDate, rawStartTime );
						var endTime   = OpenLab.utility.buildTime( rawEndDate, rawEndTime );

						if (startTime > endTime) {
							e.preventDefault();
							var message = '<div class="bp-template-notice error">Start Time must be earlier than the End Time.</div>';

							//clean up first before adding new error message
							eventDetailMetaBox.find( '.bp-template-notice' ).remove();
							eventDetailMetaBox.prepend( message );
						} else {
							eventDetailMetaBox.find( '.bp-template-notice' ).remove();
						}

					}
				);

			}

		},
		venueMapControl: function () {

			var latCheck = $( '#eo_venue_Lat' );
			var venueMap = $( '#venuemap' );

			//if there is no venue present, time to quit
			if (typeof eovenue === 'undefined' && ! venueMap.length) {
				return;
			}

			//on initial load, hide map if we have no LatLng values
			if (latCheck.val() === 'NaN' || parseInt( latCheck.val() ) === 0) {
				venueMap.css( 'display', 'none' );
			}

			OpenLab.utility.protect++;

			//going to use an interval to pick up on the map obj
			if (typeof eovenue.maps !== 'undefined' && Object.keys( eovenue.maps ).length > 0) {

				//saftey first
				clearTimeout( OpenLab.utility.menuCheck );

				eovenue.maps.venuemap.map.addListener(
					'center_changed',
					function () {
						if (latCheck.val() === 'NaN' || parseInt( latCheck.val() ) === 0) {
							venueMap.css( 'display', 'none' );
						} else {
							venueMap.css( 'display', 'block' );
						}

					}
				);

			} else {

				if (OpenLab.utility.protect < 2000) {
					OpenLab.utility.mapCheck = setTimeout( OpenLab.utility.venueMapControl(), 50 );
				}

			}

		},
		venueDropdownControl: function () {

			var dropdownSelector = $( '#venue_select' );

			OpenLab.utility.protect++;

			if (dropdownSelector.length) {

				var comboBoxSelector = $( '#venue_select.ui-combobox-input' );

				if (comboBoxSelector.length) {

					//safety first
					clearTimeout( OpenLab.utility.uiCheck );

					comboBoxSelector.on(
						"autocompletesearch",
						function (event, ui) {

							event.preventDefault();

						}
					);

				} else {

					if (OpenLab.utility.protect < 2000) {
						OpenLab.utility.uiCheck = setTimeout( OpenLab.utility.venueDropdownControl(), 50 );
					}

				}
			}

		},
		convertTimeToNum: function (time) {
			var hoursMinutes = time.split( /[.:]/ );
			var hours        = parseInt( hoursMinutes[0], 10 );

			var partOfDay = 0;

			if (hoursMinutes[1].indexOf( 'pm' ) !== -1) {
				partOfDay = 12;
			}

			var minutes = hoursMinutes[1] ? parseInt( hoursMinutes[1], 10 ) : 0;

			return partOfDay + hours + minutes / 60;
		},
		buildTime: function (date, time) {
			var d         = new Date();
			var dateParts = date.split( '-' );
			d.setFullYear( dateParts[2] );
			d.setMonth( dateParts[0] );
			d.setDate( dateParts[1] );

			var timeParts = time.split( /[.:]/ );
			var hour      = parseInt( timeParts[0] );
			var min       = parseInt( timeParts[1].substr( 0, 2 ) );
			var amOrPm    = timeParts[1].substr( 2 );

			if ('pm' === amOrPm && hour < 12) {
				hour = hour + 12;
			} else if ('am' === amOrPm && hour === 12) {
				//clock strikes midnight
				hour = 0;
			}

			d.setHours( hour );
			d.setMinutes( min );

			return d;
		},
		calendarFiltering: function (args, calendar) {

			if (calendar.defaultview === 'agendaWeek') {
				args.scrollTime = '08:00:00';
				args.viewRender = function (view, element) {
					OpenLab.utility.calendarScrollBarPadding( view, element );
					OpenLab.utility.calendarButtonCustomization( view, element );
				}
			} else {
				args.viewRender = function (view, element) {
					OpenLab.utility.calendarScrollBarPadding( view, element );
					OpenLab.utility.calendarButtonCustomization( view, element );
				}
			}

			return args;

		},
		calendarScrollBarPadding: function (view, element) {

			if (view.name === 'agendaWeek') {

				var width = OpenLab.utility.getScrollBarWidth();

				$( '.eo-fullcalendar .fc-row.fc-widget-header' ).wrap( "<div class='fc-header-wrapper'></div>" );

				$( '.eo-fullcalendar .fc-day-grid, .eo-fullcalendar .fc-header-wrapper' ).css(
					{
						'border-right': width + 'px #f3f3f3 solid'
					}
				);

			}

		},
		calendarButtonCustomization: function (view, element) {

			//add sr-only text for accessibility
			var buttons = $( '.eo-fullcalendar .fc-button-group' );

			//get viewtype
			var viewLabel = 'Month';

			if (view.name === 'agendaWeek') {
				viewLabel = 'Week';

				//if this is a week view, also fill in empty table header
				$( '.fc-agendaWeek-view .fc-axis.fc-widget-header' ).text( 'Time' );

			}

			buttons.find( '.fc-button' ).each(
				function () {

					var thisButton = $( this );

					var direction = 'Previous';

					if (thisButton.hasClass( 'fc-next-button' )) {
						direction = 'Next';
					}

					var label = '<span class="sr-only">' + direction + ' ' + viewLabel + '</span>';

					thisButton.find( '.fc-icon' ).html( label );

				}
			);

		},
		getScrollBarWidth: function () {

			var scrollDiv       = document.createElement( "div" );
			scrollDiv.className = "scrollbar-measure";
			document.body.appendChild( scrollDiv );

			var scrollbarWidth = scrollDiv.offsetWidth - scrollDiv.clientWidth;

			document.body.removeChild( scrollDiv );

			return scrollbarWidth;

		},
		setUpNewMembersBox: function (resize) {

			if (resize) {
				//OpenLab.utility.newMembers.html(OpenLab.utility.newMembersHTML);
				OpenLab.utility.newMembers.trigger( 'refreshCarousel', '[all]' )
			} else {
				OpenLab.utility.newMembers     = $( '#home-new-member-wrap' );
				OpenLab.utility.newMembersHTML = $( '#home-new-member-wrap' ).html();

				//this is for the new OpenLab members slider on the homepage
				OpenLab.utility.newMembers.jCarouselLite(
					{
						circular: true,
						btnNext: ".next",
						btnPrev: ".prev",
						vertical: false,
						visible: 2,
						auto: true,
						speed: 200,
						autoWidth: true,
					}
				);
			}

			$( '#home-new-member-wrap' ).css( 'visibility', 'visible' ).hide().fadeIn(
				700,
				function () {
					OpenLab.truncation.truncateOnTheFly( false, true );

				}
			);
		},
		refreshActivity: function () {

			var refreshActivity = $( '#refreshActivity' );

			if ( ! refreshActivity.length) {
				return;
			}

			var activityContainer = $( '#whatsHappening' );

			//safety first
			refreshActivity.off( 'click' );

			refreshActivity.on(
				'click',
				function (e) {

					e.preventDefault();
					refreshActivity.addClass( 'fa-spin' );

					$.ajax(
						{
							type: 'GET',
							url: ajaxurl,
							data:
							{
								action: 'openlab_ajax_return_latest_activity',
								nonce: localVars.nonce
							},
							success: function (data, textStatus, XMLHttpRequest)
						{
								refreshActivity.removeClass( 'fa-spin' );
								if (data === 'exit') {
									//for right now, do nothing
								} else {
									activityContainer.html( data );
								}
							},
							error: function (MLHttpRequest, textStatus, errorThrown) {
								refreshActivity.removeClass( 'fa-spin' );
								console.log( errorThrown );
							}
						}
					);

				}
			);

		},
		refreshActivity: function () {

			var refreshActivity = $( '#refreshActivity' );

			if ( ! refreshActivity.length) {
				return;
			}

			var activityContainer = $( '#whatsHappening' );

			//safety first
			refreshActivity.off( 'click' );

			refreshActivity.on(
				'click',
				function (e) {

					e.preventDefault();
					refreshActivity.addClass( 'fa-spin' );

					$.ajax(
						{
							type: 'GET',
							url: ajaxurl,
							data:
							{
								action: 'openlab_ajax_return_latest_activity',
								nonce: localVars.nonce
							},
							success: function (data, textStatus, XMLHttpRequest)
						{
								refreshActivity.removeClass( 'fa-spin' );
								if (data === 'exit') {
									//for right now, do nothing
								} else {
									activityContainer.html( data );
								}
							},
							error: function (MLHttpRequest, textStatus, errorThrown) {
								refreshActivity.removeClass( 'fa-spin' );
								console.log( errorThrown );
							}
						}
					);

				}
			);

		},
		refreshWhatsHappeningAtCityTech: function () {

			var refreshActivity = $( '#refresh-activity-ct' );

			if ( ! refreshActivity.length ) {
				return;
			}

			var activityContainer = $( '#whats-happening-ct .fade-wrapper' );

			//safety first
			refreshActivity.off( 'click' );

			refreshActivity.on(
				'click',
				function (e) {
					e.preventDefault();
					OpenLab.utility.loadWhatsHappeningAtCityTech();
				}
			);

		},
		initAcademicUnitSelects: function() {
			// Store the full state of academic unit options for later filtering
			$( '.academic-unit-type-select select' ).each(
				function() {
					var selectId = $( this ).attr( 'id' );
					if ( ! selectId ) {
						console.warn( 'Academic unit select found without an id attribute', this );
						return;
					}

					var options = [];
					$( this ).find( 'option' ).each(
						function() {
							options.push({
								value: $( this ).val(),
								text: $( this ).text(),
								academicUnitType: $( this ).data( 'academic-unit-type' ),
								parent: $( this ).data( 'parent' ),
								classes: $( this ).attr( 'class' ) || '',
								selected: $( this ).is( ':selected' )
							});
						}
					);
					OpenLab.utility.fullAcademicUnitOptions[selectId] = options;
				}
			);

			// Attach change event listeners
			$( '.academic-unit-type-select select' ).on(
				'change',
				function(e) {
					OpenLab.utility.updateAcademicUnitFilters( e.target );
				}
			);

			// Initial update. Directory pages print the filter form twice (sidebar
			// and mobile drawer), so each form is updated on its own.
			$( '.academic-unit-type-select' ).closest( 'form' ).each(
				function() {
					OpenLab.utility.updateAcademicUnitFilters( null, this );
				}
			);
		},

		updateAcademicUnitFilters: function( changedSelect, form ) {
			var selectedSlugs  = [];

			// Only touch the selects in the form being changed.
			var $form = changedSelect ? $( changedSelect ).closest( 'form' ) : $( form );

			// Helper function to check if a value represents "no selection"
			// Both empty string and "all" are treated as no selection
			var isNoSelection = function( value ) {
				return !value || value === '' || value === 'all';
			};

			// Determine mutual exclusion based on which select changed
			var excludeUnitType = '';
			var $schoolSelect = $form.find( 'select[data-unittype="school"]' );
			var $officeSelect = $form.find( 'select[data-unittype="office"]' );

			// topLevelChanged is true only on user-initiated changes to a school/office selector,
			// never on the initial page-load call (changedSelect === null). This prevents the
			// department value pre-selected via URL params from being wiped on load.
			var topLevelChanged = false;

			if ( changedSelect ) {
				var changedUnitType = $( changedSelect ).data( 'unittype' );
				var changedValue = $( changedSelect ).val();

				// If a school or office was selected (not empty and not "all"), disable and clear the other
				if ( changedUnitType === 'school' && !isNoSelection( changedValue ) ) {
					excludeUnitType = 'office';
					$officeSelect.val( '' ).prop( 'disabled', true );
					topLevelChanged = true;
				} else if ( changedUnitType === 'office' && !isNoSelection( changedValue ) ) {
					excludeUnitType = 'school';
					$schoolSelect.val( '' ).prop( 'disabled', true );
					topLevelChanged = true;
				} else if ( changedUnitType === 'school' || changedUnitType === 'office' ) {
					// If school or office was cleared (set to empty or "all"), re-enable the other
					$schoolSelect.prop( 'disabled', false );
					$officeSelect.prop( 'disabled', false );
					topLevelChanged = true;
				}
			} else {
				// Initial load - determine state from current values
				var schoolValue = $schoolSelect.val();
				var officeValue = $officeSelect.val();

				if ( !isNoSelection( schoolValue ) ) {
					excludeUnitType = 'office';
					$officeSelect.prop( 'disabled', true );
				} else if ( !isNoSelection( officeValue ) ) {
					excludeUnitType = 'school';
					$schoolSelect.prop( 'disabled', true );
				}
			}

			// Build selectedSlugs from the selected units (excluding the disabled type)
			// Note: both empty string and "all" are treated as "no selection" and don't add to filter
			var $selectedUnits = $form.find( '.academic-unit:selected' );
			$selectedUnits.each(
				function( k, v ) {
					// Skip empty values and "all" - they mean "no filter"
					if ( !v.value || v.value === '' || v.value === 'all' ) {
						return;
					}

					var $option = $( v );
					var optionUnitType = $option.data( 'academic-unit-type' );

					// Skip if this is the excluded unit type
					if ( excludeUnitType !== '' && optionUnitType === excludeUnitType ) {
						return;
					}

					selectedSlugs.push( v.value );
				}
			);

			// Rebuild options for each academic unit selector based on selected parents
			var $academicUnitSelectors = $form.find( '.academic-unit-type-select select' );
			$academicUnitSelectors.each(
				function( k, v ) {
					var $select = $( v );
					var selectId = $select.attr( 'id' );
					var isDepartmentSelect = 'department' === $select.data( 'unittype' );
					var currentValue = $select.val();

					// Get the full list of options for this select from memory
					var fullOptions = OpenLab.utility.fullAcademicUnitOptions[selectId];
					if ( ! fullOptions ) {
						console.warn( 'No stored options found for select', selectId );
						return;
					}

					// If this is the department select and a top-level selection changed, reset its value
					if ( isDepartmentSelect && topLevelChanged ) {
						currentValue = ''; // Reset to empty selection
					}

					// Work out which options belong in the select, based on parent selection
					var includedOptions = [];
					var hasEnabledOptions = false;
					$.each(
						fullOptions,
						function( idx, optionData ) {
							var thisParent = optionData.parent;
							var shouldInclude = false;

							// Always include empty option and "all" option
							if ( optionData.value === '' || optionData.value === 'all' ) {
								shouldInclude = true;
							}
							// Include items with no parent
							else if ( 'undefined' === typeof thisParent || thisParent === '' ) {
								shouldInclude = true;
							}
							// If no parent filter is active (selectedSlugs is empty), show all departments
							else if ( selectedSlugs.length === 0 ) {
								shouldInclude = true;
							}
							// Include items whose parent is selected
							else if ( -1 !== selectedSlugs.indexOf( thisParent ) ) {
								shouldInclude = true;
							}

							if ( shouldInclude ) {
								includedOptions.push( optionData );

								var optionClasses = optionData.classes || '';
								if ( optionClasses.indexOf( 'academic-unit-nonempty' ) !== -1 ) {
									hasEnabledOptions = true;
								}
							}
						}
					);

					// Leave the options alone when they wouldn't change. Removing the
					// options of the select that was just changed makes VoiceOver on iOS
					// lose its place and jump to the top of the page.
					var currentOptionValues = $select.find( 'option' ).map( function() { return this.value; } ).get();
					var includedOptionValues = $.map( includedOptions, function( optionData ) { return optionData.value; } );

					if ( currentOptionValues.join( '\n' ) === includedOptionValues.join( '\n' ) ) {
						if ( currentValue !== $select.val() ) {
							$select.val( currentValue );
						}
					} else {
						// Clear current options
						$select.empty();

						$.each(
							includedOptions,
							function( idx, optionData ) {
								var $option = $( '<option></option>' )
									.val( optionData.value )
									.text( optionData.text )
									.attr( 'class', optionData.classes )
									.data( 'academic-unit-type', optionData.academicUnitType )
									.data( 'parent', optionData.parent );

								// Select this option if it matches currentValue
								if ( optionData.value === currentValue ) {
									$option.prop( 'selected', true );
								}

								$select.append( $option );
							}
						);
					}

					// Only disable Department select if it has no enabled options
					// School and Office selects are controlled by mutual exclusion logic
					if ( isDepartmentSelect ) {
						if ( ! hasEnabledOptions ) {
							$select.prop( 'disabled', true );
						} else {
							$select.prop( 'disabled', false );
						}
					}
				}
			);
		},
		sliderTagManagerTracking: function () {

			//record slider nav clicks
			$( '.camera_pag li' ).on(
				'click',
				function () {

					dataLayer.push(
						{
							'event': 'openlab.click',
							'category': 'slider.nav',
							'label': $( '.cameraContents .cameraContent.cameracurrent h2' ).text()
						}
					);

				}
			);

		},
		EmailSettingsA11y: function() {
			$( '.notification-settings' ).find( 'th.icon' ).each(
				function() {
					$( this ).html( '<span class="bp-screen-reader-text">Icon column</span>' );
				}
			);
		},
		WpLinkA11y: function() {
			var $wpLinkInput = $( '.wp-link-input' );
			if ( 0 === $wpLinkInput.length ) {
				return;
			}

			$wpLinkInput.find( 'input' ).each( function() {
				if ( $( this ).is( ':hidden' ) ) {
					// Generate a unique ID for the element.
					var id = 'wp-link-hidden-' + Math.random().toString( 36 ).substr( 2, 9 );
					$( this ).attr( 'id', id );
					$( this ).after( '<label for="' + id + '" class="screen-reader-text">Link search</label>' );
				}

			} );
		},
		initCollapsibleDefinitions: function() {
			$( '.collapsible-definition-label' ).on(
				'click',
				function( e ) {
					const $clicked = $( e.target );
					const $def     = $clicked.closest( '.collapsible-definition' );
					const $icon    = $def.find( 'i.fa' );

					if ( $def.hasClass( 'show-definition-text' ) ) {
						$icon.removeClass( 'fa-chevron-circle-down' ).addClass( 'fa-chevron-circle-right' );
						$def.removeClass( 'show-definition-text' );
					} else {
						$icon.removeClass( 'fa-chevron-circle-right' ).addClass( 'fa-chevron-circle-down' );
						$def.addClass( 'show-definition-text' );
					}
				}
			);
		},
		loadWhatsHappeningAtCityTech: function() {
			const $whatsHappening = $( '#whats-happening-ct' );
			if ( 0 === $whatsHappening.length ) {
				return;
			}

			const $fadeWrapper = $whatsHappening.find( '.fade-wrapper' );

			const refreshButton = $whatsHappening.closest( '.left-box' ).find( '.fa-refresh' );

			refreshButton.addClass( 'fa-spin' );
			$fadeWrapper.fadeOut( 700 );

			$.ajax(
				localVars.whatsHappeningAtCityTechEndpoint,
				{
					success: function( data, textStatus, XMLHttpRequest ) {
						$fadeWrapper.html( data ).fadeIn( 700 );
						refreshButton.removeClass( 'fa-spin' );
					},
					error: function( XMLHttpRequest, textStatus, errorThrown ) {
						console.log( errorThrown );
						refreshButton.removeClass( 'fa-spin' );
					}
				}
			);
		},
		initClickableCards: function() {
			const cards = document.querySelectorAll('.clickable-card');

			Array.prototype.forEach.call(cards, card => {
				let down, up;
				const link = card.querySelector('.item-title a');

				card.onmouseenter = (event) => card.classList.add('card-is-hovered')
				card.onmouseleave = (event) => card.classList.remove('card-is-hovered')

				card.onmousedown = () => down = +new Date();
				card.onmouseup = (e) => {
					let rightclick = false;

					// Old Netscape.
					if (e.which && e.which === 3) {
						rightclick = true;

					// Microsoft or W3C model.
					} else if (e.button && e.button === 2) {
						rightclick = true;
					}

					if (rightclick) {
						return;
					}

					up = +new Date();
					if ((up - down) < 200) {
						link.click();
					}
				}

				card.style.cursor = 'pointer';
			});
		},
		initAvatarUploadCustomizations: function() {
			const avatarUploadForm = document.getElementById( 'avatar-upload-form' );
			if ( ! avatarUploadForm ) {
				return;
			}

			const checkButton = () => {
				const fileInput = avatarUploadForm.querySelector( 'input[type="file"]' );
				const submitButton = avatarUploadForm.querySelector( 'input[type="submit"]' );

				if ( ! submitButton ) {
					return;
				}

				if ( fileInput.value ) {
					submitButton.removeAttribute( 'disabled' );
				} else {
					submitButton.setAttribute( 'disabled', 'disabled' );
				}
			}

			checkButton();
			avatarUploadForm.addEventListener( 'change', checkButton );
		},
		setUpNav: function() {
			// Support both legacy class and new unified class for the drawer container.
			const drawer = document.querySelector('.openlab-drawer-container') || document.querySelector('.openlab-navbar-drawer');
			const announcer = document.getElementById('drawer-announcer') || document.getElementById('flyout-announcer');

			if (!drawer) {
				return;
			}

			// Flag to track when navigating between submenu panels
			// This prevents handleFocusLeave from closing the drawer during submenu navigation
			let isNavigatingToSubmenu = false;

			// Flag to track when a toggle button is being actively clicked/activated
			// This prevents handleFocusLeave from interfering with the toggle's click handler
			let isTogglingDrawer = false;

			// Flag to track whether a mouse button is held down inside the drawer.
			// Safari does not focus <a> elements on click, so a mousedown on a drawer link
			// causes focusout to fire with document.activeElement === body. Without this
			// guard, handleFocusLeave would call closeAllDrawers() (setting drawer.inert=true)
			// before the click event fires, preventing navigation.
			let isMouseDownInDrawer = false;

			// Tracks whether the most recent mousedown inside the drawer landed on a
			// .flyout-subnav-heading element.  These are non-focusable label items, so
			// clicking them moves focus to body and would otherwise cause handleFocusLeave
			// to close the drawer.  The flag is consumed (and cleared) inside the
			// handleFocusLeave setTimeout so it outlives the mouseup that resets
			// isMouseDownInDrawer.
			let mouseDownOnSubnavHeading = false;

			drawer.addEventListener('mousedown', (e) => {
				isMouseDownInDrawer = true;
				mouseDownOnSubnavHeading = !!e.target.closest('.flyout-subnav-heading');
			});
			document.addEventListener('mouseup', () => { isMouseDownInDrawer = false; });

			// Track which toggle opened the current flyout
			// Used to return focus to the correct toggle when closing via backward navigation
			let currentOpenToggle = null;

			// Initialize all flyout panels as inert.
			// Using the native 'inert' attribute instead of aria-hidden for better accessibility.
			// The inert attribute prevents interaction and removes elements from the accessibility tree.
			// Supported in all modern browsers: Chrome 102+, Firefox 112+, Safari 15.5+
			document.querySelectorAll('.drawer-panel').forEach(panel => {
				panel.inert = true;
			});

			// Helper function to announce flyout state changes for screen readers
			const announceFlyout = function(menuName, isOpening) {
				if (!announcer) return;

				const action = isOpening ? 'opened' : 'closed';
				announcer.textContent = `${menuName} menu ${action}`;

				// Clear the announcement after a short delay
				setTimeout(() => {
					announcer.textContent = '';
				}, 1000);
			};

			// Helper function to get menu name from ID.
			// For navbar drawers, uses a known map. For other drawers, tries to extract
			// the name from the drawer's heading or falls back to a generic name.
			const getMenuName = function(menuId) {
				const nameMap = {
					'favorites-flyout': 'Favorites',
					'my-openlab-flyout': 'My OpenLab',
					'login-flyout': 'Sign In',
					'main-menu-flyout': 'Main Menu'
				};

				if (nameMap[menuId]) {
					return nameMap[menuId];
				}

				// Try to get the name from the drawer's heading.
				const menu = document.getElementById(menuId);
				if (menu) {
					const heading = menu.querySelector('.flyout-heading');
					if (heading) {
						const headingText = heading.textContent.trim();
						if (headingText) {
							return headingText;
						}
					}
				}

				return 'Menu';
			};

			const getToggleForFlyout = function(flyoutId) {
				if (flyoutId) {
					return document.querySelector(`[aria-controls="${flyoutId}"], [data-drawer-toggle="${flyoutId}"]`);
				}

				return document.querySelector('.drawer-toggle[aria-expanded="true"], .navbar-flyout-toggle[aria-expanded="true"]');
			};

			// Function to close all drawers
			const closeAllDrawers = function(returnFocusTo = null) {
				// Announce closure if any drawer was open
				const openMenu = document.querySelector('.flyout-menu.is-open');
				if (openMenu && announcer) {
					announceFlyout(getMenuName(openMenu.id), false);
				}

				document.querySelectorAll('.navbar-action-link-toggleable').forEach(el =>
					el.classList.remove('is-open')
				);

				document.querySelectorAll('.flyout-menu').forEach(el =>
					el.classList.remove('is-open')
				);

				// Reset all drawer toggle buttons (both navbar and external).
				document.querySelectorAll('.navbar-flyout-toggle, .drawer-toggle').forEach(el =>
					el.setAttribute('aria-expanded', 'false')
				);

				document.body.classList.remove('drawer-open');
				drawer.inert = true;
				drawer.classList.remove('is-open');

				// Restore page content to the accessibility tree.
				const pageTable = document.querySelector('.page-table');
				if (pageTable) {
					pageTable.inert = false;
				}

				// Set all panels as inert and reset their state
				document.querySelectorAll('.drawer-panel').forEach(panel => {
					panel.inert = true;
					// Reset panel states to ensure clean slate when reopening
					panel.classList.remove('active', 'covered', 'is-leaving');
				});

				// Close all submenus
				document.querySelectorAll('.flyout-submenu').forEach(el => {
					el.hidden = true;
				});
				document.querySelectorAll('.flyout-submenu-toggle').forEach(el =>
					el.setAttribute('aria-expanded', 'false')
				);

				// Clear the current open toggle reference
				currentOpenToggle = null;

				// Return focus if specified
				if (returnFocusTo) {
					// Small delay to ensure drawer is closed before moving focus
					setTimeout(() => {
						returnFocusTo.focus();
					}, 50);
				}
			};

			// Helper function to open a flyout menu
			const openFlyout = function(toggle) {
				const isOpen = toggle.getAttribute('aria-expanded') === 'true';

				// Close all open menus first
				closeAllDrawers();

				// If was closed, open it
				if ( ! isOpen ) {
					const menuId = toggle.getAttribute('aria-controls') || toggle.getAttribute('data-drawer-toggle');
					const menu = document.getElementById(menuId);

					if (!menu) {
						return;
					}

					// Re-query the drawer container to ensure we have the right one containing this menu
					const actualDrawer = menu.closest('.openlab-drawer-container') || drawer;

					menu.classList.add('is-open');

					const defaultPanelId = menu.getAttribute('data-default-panel');
					const defaultPanel = defaultPanelId ? document.getElementById( defaultPanelId ) : null;
					if ( defaultPanel ) {
						defaultPanel.classList.add('active');
						defaultPanel.inert = false;
					}

					document.body.classList.add( 'drawer-open' );
					actualDrawer.inert = false;
					actualDrawer.classList.add('is-open');
					actualDrawer.scrollTop = 0;

					toggle.setAttribute('aria-expanded', 'true');

					// Add is-open class to navbar toggleable parent if it exists
					const toggleableParent = toggle.closest( '.navbar-action-link-toggleable' );
					if (toggleableParent) {
						toggleableParent.classList.add( 'is-open' );
					}

					// Store the toggle that opened this flyout
					// This allows us to return focus to the correct toggle when closing
					currentOpenToggle = toggle;

					// Announce that the menu opened
					announceFlyout(getMenuName(menuId), true);

					// Move focus to first menu item after inert is removed and drawer is fully open
					// Use requestAnimationFrame to ensure browser has processed the inert removal
					requestAnimationFrame(() => {
						requestAnimationFrame(() => {
							// Try to find the first focusable menu item (link, button, or input)
							// Prefer actual menu items over the close button
							let firstFocusable = null;

							// For login flyout, focus on the username input
							if (menuId === 'login-flyout') {
								firstFocusable = menu.querySelector('#navbar-user-login');
							}

							// For other flyouts, focus on first link or button in the drawer-list,
							// or first form element in drawer-content
							if (!firstFocusable) {
								firstFocusable = menu.querySelector(
									'.flyout-heading a, ' +
									'.drawer-list a, ' +
									'.drawer-list button, ' +
									'.drawer-content input:not([type="hidden"]), ' +
									'.drawer-content select, ' +
									'.drawer-content textarea, ' +
									'.drawer-content button'
								);
							}

							// Fallback to close button if no menu items found
							if (!firstFocusable) {
								firstFocusable = menu.querySelector('.flyout-close-button');
							}

							if (firstFocusable) {
								firstFocusable.focus();
							}

							// Hide page content from the accessibility tree now that focus is
							// secured inside the drawer. Deferring this prevents the browser
							// from moving focus (and disrupting click dispatch) during mousedown.
							const pageTable = document.querySelector('.page-table');
							if (pageTable) {
								pageTable.inert = true;
							}
						});
					});
				}
			};

			// Helper function to attach drawer toggle handlers to a button.
			const attachToggleHandlers = function(toggle) {
				// Handle mouse interactions on mousedown (fires before focusout)
				// This prevents the race condition with handleFocusLeave
				toggle.addEventListener('mousedown', (e) => {
					e.preventDefault();
					isTogglingDrawer = true;
					openFlyout(toggle);
					// isTogglingDrawer is cleared by the document click handler below.
					// We intentionally do NOT clear it here with setTimeout(0), because
					// when the drawer slides over the cursor on open, mouseup fires on
					// the drawer and the browser dispatches click on document.body (the
					// common ancestor). Keeping the flag true through that click prevents
					// the document click handler from calling closeAllDrawers().
				});

				// Handle keyboard events for Enter/Space
				// keydown fires before focusout, so this prevents the race condition
				toggle.addEventListener('keydown', (e) => {
					if (e.key === 'Enter' || e.key === ' ') {
						e.preventDefault();
						isTogglingDrawer = true;
						openFlyout(toggle);
						// Clear flag after the handler completes
						setTimeout(() => {
							isTogglingDrawer = false;
						}, 0);
					}
				});
			};

			// Handling navbar drawer toggle buttons.
			document.querySelectorAll('.navbar-flyout-toggle').forEach(attachToggleHandlers);

			// Handling external drawer toggle buttons (mobile sidebars, etc.).
			// These use the data-drawer-toggle attribute to specify which drawer to open.
			document.querySelectorAll('.drawer-toggle[data-drawer-toggle]').forEach(attachToggleHandlers);

			// Handling flyout submenus.
			const submenuToggles = document.querySelectorAll('.flyout-submenu-toggle');
			submenuToggles.forEach( toggle => {
				const targetId = toggle.getAttribute('data-target');

				toggle.addEventListener('click', function (e) {
					e.preventDefault();

					// Update aria-expanded when opening submenu
					this.setAttribute('aria-expanded', 'true');

					// Set flag to prevent handleFocusLeave from closing the drawer
					// during the submenu navigation
					isNavigatingToSubmenu = true;

					OpenLab.utility.switchToNavPanel( targetId, true, 'forward', this.closest('.drawer-panel') );

					// Reset the flag after the panel transition completes
					const targetPanel = document.getElementById(targetId);
					if (targetPanel) {
						OpenLab.utility.runAfterTransition(targetPanel, () => {
							isNavigatingToSubmenu = false;
						}, 600);
					}
				});
			});

			// Handling back toggles in flyout submenus.
			const backToggles = document.querySelectorAll('.flyout-subnav-back');
			backToggles.forEach( toggle => {
				const handleBack = function(switchFocus) {
					const currentPanel = this.closest('.drawer-panel');
					const targetId = this.getAttribute('data-back');

					// Reset aria-expanded on submenu toggles when going back
					const targetPanel = document.getElementById(targetId);
					if (targetPanel) {
						targetPanel.querySelectorAll('.flyout-submenu-toggle').forEach(submenuToggle => {
							submenuToggle.setAttribute('aria-expanded', 'false');
						});
					}

					// Set flag to prevent handleFocusLeave from closing the drawer
					// during the back navigation
					isNavigatingToSubmenu = true;

					OpenLab.utility.switchToNavPanel(targetId, switchFocus, 'backward', currentPanel);

					// Reset the flag after the panel transition completes
					if (targetPanel) {
						OpenLab.utility.runAfterTransition(targetPanel, () => {
							isNavigatingToSubmenu = false;
						}, 600);
					}
				};

				toggle.addEventListener('click', function (e) {
					e.preventDefault();
					handleBack.call(this, true);
				});

				toggle.addEventListener('keydown', function (e) {
					if (e.key === 'Enter' || e.key === ' ') {
						e.preventDefault();
						handleBack.call(this, true);
					}
				});
			});

			document.querySelectorAll('.flyout-submenu').forEach(menu => {
				menu.hidden = true;
			});

			// Handling close buttons in flyouts.
			const closeButtons = document.querySelectorAll('.flyout-close-button, .drawer-close-button');
			closeButtons.forEach(button => {
				button.addEventListener('keydown', function (e) {
					if (e.key !== 'Tab' || e.shiftKey) {
						return;
					}

					const flyoutId = this.getAttribute('data-flyout-close');
					const toggle = getToggleForFlyout(flyoutId);

					if (!toggle) {
						return;
					}

					e.preventDefault();
					closeAllDrawers(toggle);
				});

				button.addEventListener('click', function (e) {
					e.preventDefault();

					const flyoutId = this.getAttribute('data-flyout-close');
					const toggle = getToggleForFlyout(flyoutId);

					// Close the drawer and return focus to the toggle
					closeAllDrawers(toggle);
				});
			});

			// Close flyout menus when clicking outside.
			document.addEventListener('click', function (e) {
				// Capture and clear the toggling flag. If mousedown opened the drawer,
				// the subsequent click may fire on body (when the drawer slides over
				// the cursor, mouseup lands on the drawer making body the common
				// ancestor). In that case we must not close the drawer.
				const wasToggling = isTogglingDrawer;
				isTogglingDrawer = false;

				const nav = document.querySelector('.openlab-navbar');
				const flyoutContainer = document.querySelector('.openlab-navbar-drawer, .openlab-drawer-container');
				const isClickInsideNav = nav.contains(e.target) || flyoutContainer.contains(e.target);
				const isClickOnDrawerToggle = e.target.closest('.drawer-toggle[data-drawer-toggle]');

				if (!isClickInsideNav && !isClickOnDrawerToggle) {
					if (wasToggling) return;
					closeAllDrawers();
				}
			});

			// Close flyout menus when pressing Escape key.
			document.addEventListener('keydown', function (e) {
				if (e.key === 'Escape' || e.key === 'Esc') {
					const isDrawerOpen = document.body.classList.contains('drawer-open');
					if (isDrawerOpen) {
						// Find the open toggle BEFORE closing
						const openToggle = document.querySelector('.navbar-flyout-toggle[aria-expanded="true"]');

						// Close the drawer and return focus to the toggle
						closeAllDrawers(openToggle);
					}
				}
			});

			// Close flyout menus when tabbing past them.
			// This handles the case where a user tabs through all items in a flyout
			// and the focus moves to an element outside the flyout drawer.
			// Also handles VoiceOver navigation on iOS/macOS.
			const handleFocusLeave = function(event) {
				// Use setTimeout to allow the browser to update document.activeElement
				setTimeout(() => {
					const isDrawerOpen = document.body.classList.contains('drawer-open');
					if (!isDrawerOpen) {
						return;
					}

					// Don't close the drawer if we're in the middle of navigating to a submenu
					if (isNavigatingToSubmenu) {
						return;
					}

					// Don't close the drawer if we're in the middle of toggling it
					// This prevents interference with click/keyboard activation of toggle buttons
					if (isTogglingDrawer) {
						return;
					}

					// Don't close if a mousedown is active inside the drawer (Safari fix).
					// Safari doesn't focus <a> elements on click, so without this guard the
					// focusout handler would close the drawer before the click event fires.
					if (isMouseDownInDrawer) {
						return;
					}

					// Don't close if the click landed on a .flyout-subnav-heading.
					// These are non-focusable label elements, so clicking them moves focus
					// to body, which would otherwise satisfy the "focus left the drawer"
					// condition below.  mouseup fires before this setTimeout runs, so we
					// can't rely on isMouseDownInDrawer; instead we use a dedicated flag.
					// handleFocusLeave is attached to both 'focusout' and 'blur' (capture),
					// so two setTimeout(0) callbacks are queued per click.  We must NOT
					// clear the flag synchronously here — doing so would let the second
					// callback see it as false and still close the drawer.  Instead, we
					// schedule the reset in its own setTimeout(0) so it runs after all
					// already-queued handleFocusLeave callbacks have had a chance to check it.
					if (mouseDownOnSubnavHeading) {
						setTimeout(() => { mouseDownOnSubnavHeading = false; }, 0);
						return;
					}

					// Check if the new focused element is outside the drawer
					const newFocus = document.activeElement;
					const previousFocus = event && event.target ? event.target : null;
					const nav = document.querySelector('.openlab-navbar');

					// iOS Safari blurs <select> elements to <body> while the native picker
					// is open. Treat that as a temporary focus handoff instead of closing
					// the drawer.
					const isNativeSelectPickerOpen =
						previousFocus &&
						previousFocus.tagName === 'SELECT' &&
						drawer.contains(previousFocus) &&
						(newFocus === document.body || newFocus === document.documentElement);

					if (isNativeSelectPickerOpen) {
						return;
					}

					// Don't close if focus is still in the drawer
					if (drawer.contains(newFocus)) {
						return;
					}

					// Special case: Check if focus moved to a toggle button in the navbar
					// This happens when back-tabbing from the drawer
					const isToggleButton = newFocus && newFocus.classList && newFocus.classList.contains('navbar-flyout-toggle');

					if (isToggleButton) {
						// When back-tabbing from the drawer, focus may land on the wrong toggle
						// due to DOM order. Close the drawer and redirect focus to the correct toggle.
						closeAllDrawers(currentOpenToggle);
						return;
					}

					// If focus moved outside both the drawer and navbar, close the drawer
					// and return focus to the toggle that opened it
					if (newFocus && (!nav || !nav.contains(newFocus))) {
						closeAllDrawers(currentOpenToggle);
					}
				}, 0);
			};

			// Listen for focusout (keyboard navigation)
			drawer.addEventListener('focusout', handleFocusLeave);

			// Listen for blur events which may be more reliable with screen readers
			// Using capture phase to catch blur events from child elements
			drawer.addEventListener('blur', handleFocusLeave, true);

			// Adding the just-clicked class to non-toggleable links.
			document.querySelectorAll( 'a.navbar-action-link-link' ).forEach( link => {
				link.addEventListener( 'click', function (e) {
					link.classList.add( 'just-clicked' );
				} )
			} );

			// Prevent touchmove on the drawer to avoid scrolling the page.
			document.querySelector('.openlab-navbar-drawer').addEventListener('touchmove', function (e) {
				e.stopPropagation();
			});
		},
		setUpDirectoryToggle: function() {
			// Set up focus and accessibility for directory sidebar toggles (e.g., people-archive, group-archive)
			// These use Bootstrap collapse but need proper focus management and z-index to remain accessible
			const directToggles = document.querySelectorAll('.direct-toggle');

			if (directToggles.length === 0) {
				return;
			}

			directToggles.forEach(toggle => {
				const targetId = toggle.getAttribute('data-target');
				if (!targetId) {
					return;
				}

				const sidebar = document.querySelector(targetId);
				if (!sidebar) {
					return;
				}

				// Guard against duplicate event listeners by checking if already initialized
				if (sidebar.hasAttribute('data-directory-toggle-initialized')) {
					return;
				}
				sidebar.setAttribute('data-directory-toggle-initialized', 'true');

				// Listen for Bootstrap collapse events to manage focus and accessibility
				$(sidebar).on('shown.bs.collapse', function() {
					// Remove aria-hidden from sidebar (Bootstrap handles aria-expanded on toggle)
					sidebar.removeAttribute('aria-hidden');

					// Move focus to the first focusable element in the sidebar
					// Use requestAnimationFrame to ensure sidebar is fully visible
					requestAnimationFrame(() => {
						// Comprehensive selector for focusable elements, excluding disabled and negative tabindex
						const firstFocusable = sidebar.querySelector(
							'input:not([disabled]):not([tabindex="-1"]), ' +
							'select:not([disabled]):not([tabindex="-1"]), ' +
							'textarea:not([disabled]):not([tabindex="-1"]), ' +
							'a[href]:not([tabindex="-1"]), ' +
							'button:not([disabled]):not([tabindex="-1"]), ' +
							'[tabindex]:not([tabindex="-1"])'
						);
						if (firstFocusable) {
							firstFocusable.focus();
						}
					});
				});

				$(sidebar).on('hidden.bs.collapse', function() {
					// Add aria-hidden back to sidebar (Bootstrap handles aria-expanded on toggle)
					sidebar.setAttribute('aria-hidden', 'true');

					// Return focus to the toggle button
					toggle.focus();
				});

				// Handle Escape key to close sidebar
				sidebar.addEventListener('keydown', function(e) {
					if (e.key === 'Escape' || e.key === 'Esc') {
						$(sidebar).collapse('hide');
					}
				});
			});
		},

		/**
		 * Misc accessibility functions that have to happen when content is loaded.
		 */
		accessibilityFixes: function() {
			// Shimming the plupload file input for BP avatar upload.
			var shimInput = document.querySelector( '.moxie-shim input[type="file"]' );

			if ( shimInput ) {
				shimInput.setAttribute(
					'aria-label',
					'Upload photo. You can also drag and drop an image file here.'
				);
			}

			// Add text to calendar buttons.
			setTimeout( () => {
				const fcPrevButton = document.querySelector( 'button.fc-prev-button' );
				if ( fcPrevButton ) {
					const prevButtonTextEl = document.createElement( 'span' );
					prevButtonTextEl.className = 'screen-reader-text';
					prevButtonTextEl.innerHTML = 'Previous';
					fcPrevButton.appendChild( prevButtonTextEl );
				}

				const fcNextButton = document.querySelector( 'button.fc-next-button' );
				if ( fcNextButton ) {
					const nextButtonTextEl = document.createElement( 'span' );
					nextButtonTextEl.className = 'screen-reader-text';
					nextButtonTextEl.innerHTML = 'Next';
					fcNextButton.appendChild( nextButtonTextEl );
				}
			}, 3000 );
		},

		runAfterTransition: function(el, callback, fallbackDuration = 50) {
			const style = window.getComputedStyle(el);
			const duration = parseFloat(style.transitionDuration || '0') || 0;
			const delay = parseFloat(style.transitionDelay || '0') || 0;
			const total = (duration + delay) * 1000;

			let fired = false;

			const handler = () => {
				if (fired) {
					console.log('Handler already fired, exiting');
					return;
				}
				fired = true;
				el.removeEventListener('transitionend', handler);
				callback();
			};

			if (total > 0) {
				el.addEventListener('transitionend', handler);
			} else {
				setTimeout(handler, fallbackDuration);
			}
		},
		switchToNavPanel: function(panelId, switchFocus, direction = 'forward', previousPanel = null) {

			const targetPanel = document.getElementById(panelId);
			previousPanel = previousPanel || document.querySelector('.drawer-panel.active');

			// Set previous panel as inert
			if (previousPanel) {
				previousPanel.inert = true;
			}

			// Animate out
			if (previousPanel) {
				if (direction === 'forward') {
					previousPanel.classList.add('covered');
				} else {
					previousPanel.classList.add('is-leaving');
				}
			}

			// Animate in
			targetPanel.classList.add('active');
			targetPanel.inert = false;

			// Cleanup
			if (previousPanel) {
				OpenLab.utility.runAfterTransition(previousPanel, () => {
					previousPanel.classList.remove('active', 'is-leaving', 'covered');
				}, 600);
			}

			// Focus management
			if (switchFocus) {
				const firstFocusable = targetPanel.querySelector('.flyout-heading a, .drawer-list button, .drawer-list a');
				if (firstFocusable) {
						OpenLab.utility.runAfterTransition(targetPanel, () => {
							firstFocusable.focus();
						});
					}
			} else {
				const focusedElement = document.activeElement;
				if (focusedElement && focusedElement.blur) focusedElement.blur();
			}

			const drawer = document.querySelector('.openlab-navbar-drawer');
			drawer.scrollTop = 0;
		},
		setUpItemList: function() {
			// + button on Related Links List Settings
			$add_new_link = $( '.link-add' );

			// Remove all previous handlers.
			$add_new_link.off( 'click' );

			$add_new_link.on(
				'click',
				function ( e ) {
					OpenLab.utility.createNewLinkField( e.target );
				}
			);

			$linkItems = $('.link-edit-items');
			$linkItems.on(
				'click',
				'.link-remove',
				function(e) {
					// If this is the only item, just clear the boxes. Otherwise, remove row.
					var $thisLink = $(e.target).closest('li');
					if ( $thisLink.siblings( 'li' ).length === 0 ) {
						$thisLink.find( 'input,select' ).val( '' );
					} else {
						$thisLink.remove();
					}
				}
			);
		},
		createNewLinkField: function( addNewButton ) {
			var $thisList = $( addNewButton ).closest( '.link-edit-items' ).find( 'ul' );

			var $cloned_link_fields = $thisList.find('li:first-child').clone();

			// Get count of existing link fields for the iterator
			var links_count = $thisList.children( 'li' ).length + 1;

			// Swap label:for and input:id attributes
			$cloned_link_fields.html(
				function (i, old_html) {
					return old_html.replace( /(\-links\-)[0-9]+\-(name|url)/g, '$1' + links_count + '-$2' );
				}
			);

			// Swap name iterator
			$cloned_link_fields.html(
				function (i, old_html) {
					return old_html.replace( /(\-links\[)[0-9]+(\])/g, '$1' + links_count + '$2' );
				}
			);

			$cloned_link_fields.find( 'input,select' ).val( '' );

			// Add new fields to the DOM
			$thisList.append( $cloned_link_fields );
		}
	}
})( jQuery, OpenLab );

(function ($) {
	var $linkItems;

	$( document ).ready(
		function () {

			OpenLab.utility.init();

			// Workshop fields on Contact Us
			function toggle_workshop_meeting_items() {
				if ( ! ! contact_us_topic) {
					if ('Request a Workshop / Meeting' == contact_us_topic.value) {
						$workshop_meeting_items.slideDown( 'fast' );
					} else {
						$workshop_meeting_items.slideUp( 'fast' );
					}
				}
			}

			function toggle_other_details() {
				if ('Other (please specify)' == $reason_for_request.val()) {
					$other_details.slideDown( 'fast' );
				} else {
					$other_details.slideUp( 'fast' );
				}
			}

			OpenLab.utility.setUpItemList();

			var contact_us_topic    = document.getElementById( 'contact-us-topic' );
			$workshop_meeting_items = jQuery( '#workshop-meeting-items' );
			jQuery( '#contact-us-topic' ).on(
				'change',
				function () {
					toggle_workshop_meeting_items();
				}
			);
			toggle_workshop_meeting_items();

			// Move the contact form output field to the bottom of the form.
			var contact_us_response_output = jQuery( '.wpcf7-response-output' );
			if (contact_us_response_output.length > 0) {
				contact_us_response_output.appendTo( contact_us_response_output.closest( 'form' ) );
			}

			$other_details      = jQuery( '#other-details' );
			$reason_for_request = jQuery( '#reason-for-request' );
			$reason_for_request.on(
				'change',
				function () {
					toggle_other_details();
				}
			);
			toggle_other_details();

			jQuery( '#wds-accordion-slider' ).easyAccordion(
				{
					autoStart: true,
					slideInterval: 6000,
					slideNum: false
				}
			);

			jQuery( "#header #menu-item-40 ul li ul li a" ).prepend( "+ " );

			// this add an onclick event to the "New Topic" button while preserving
			// the original event; this is so "New Topic" can have a "current" class
			$( '.show-hide-new' ).on( 'click',
				function () {
					var origOnClick = $( '.show-hide-new' ).onclick;
					return function (e) {
						if (origOnClick != null && ! origOnClick()) {
							return false;
						}
						return true;
					}
				}
			);

			window.new_topic_is_visible = $( '#new-topic-post' ).is( ":visible" );
			$( '.show-hide-new' ).on( 'click',
				function () {
					if (window.new_topic_is_visible) {
						$( '.single-forum #message' ).slideUp( 300 );
						window.new_topic_is_visible = false;
					} else {
						$( '.single-forum #message' ).slideDown( 300 );
						window.new_topic_is_visible = true;
					}
				}
			);

			//printing page
			if ($( '.print-page' ).length) {
				$( '.print-page' ).on(
					'click',
					function (e) {
						e.preventDefault();
						window.print();
					}
				);
			}

			function clear_form() {
				document.getElementById( 'group_seq_form' ).reset();
			}

			//member profile friend/cancel friend hover fx
			if ($( '.btn.is_friend.friendship-button' ).length) {
				var allButtons = $( '.btn.is_friend.friendship-button' );
				allButtons.each(
					function () {
						var thisButton     = $( this );
						var thisButtonHTML = $( this ).html();
						thisButton.hover(
							function () {
								thisButton.html( '<span class="pull-left"><i class="fa fa-user"></i> Cancel Friend</span><i class="fa fa-minus-circle pull-right"></i>' );
							},
							function () {
								thisButton.html( thisButtonHTML );
							}
						);
					}
				);
			}

			//member notificatoins page - injecting Bootstrap classes
			if ($( 'table.notification-settings' ).length) {
				$( 'table.notification-settings' ).each(
					function () {
						$( this ).addClass( 'table' );
					}
				);
			}

			//clear login form
			if ($( '#user-login' ).length) {
				$( '#sidebar-user-login, #sidebar-user-pass' ).on(
					'focus',
					function () {
						$( this ).attr( 'placeholder', '' );
					}
				);
			}

			// Move the 'public group' notification setting.
			var public_group_not = $( '#groups-notification-settings-joined-my-public-group' );
			if (public_group_not.length) {
				public_group_not.remove();
				$( '#groups-notification-settings-request' ).after( public_group_not );
			}

				$( '#bp-group-documents-folder-delete' ).on( 'click',
					function(e){
						if ( confirm( 'Are you sure you wish to permanently delete this folder? The files associated with this folder will not be deleted.' ) ) {
							return true;
						}
						return false;
					}
				);

			$('input[name="group-status"]').on(
				'change',
				function( e ) {
					var statusClasses = [ 'public-group', 'private-group', 'hidden-group' ];
					var newStatusClass = e.target.value + '-group';

					if ( -1 === statusClasses.indexOf( newStatusClass ) ) {
						return;
					}

					$( '.panel-privacy-membership-settings' ).removeClass( statusClasses.join( ' ' ) ).addClass( newStatusClass );
				}
			);

		}
	);//end document.ready

	$( window ).on(
		'resize',
		function (e) {

			clearTimeout( resizeTimer );
			resizeTimer = setTimeout(
				function () {

					OpenLab.utility.adjustLoginBox();

					if ($( '#home-new-member-wrap' ).length) {
						OpenLab.utility.setUpNewMembersBox( true );
					}

				},
				250
			);

		}
	);

	$( window ).on( 'load',
		function () {

			$( 'html' ).removeClass( 'page-loading' );
			OpenLab.utility.detectZoom();
			OpenLab.utility.initAcademicUnitSelects();
			OpenLab.utility.venueMapControl();
			OpenLab.utility.venueDropdownControl();

			//setting equal rows on homepage group list
			equal_row_height();

			//camera js slider on home
			if ($( '.camera_wrap' ).length) {
				$( '.camera_wrap' ).camera(
					{
						autoAdvance: true,
						loader: 'none',
						fx: 'simpleFade',
						playPause: true,
						height: '295px',
						navigation: true,
						navigationHover: false,
						mobileNavHover: false,
						onLoaded: function () {

							var cameraImages = $( '.camera_wrap .camera_target' );

							//have to do this because on first load, the first image is not
							//actually 'loaded' per se
							if ( ! cameraImages.hasClass( 'fully-loaded' )) {

								cameraImages.addClass( 'fully-loaded' );

								//initiate GTM tracking
								OpenLab.utility.sliderTagManagerTracking();

							}

						},
						onEndTransition: function () {

							//record slider link clicks
							$( '.cameraContents .cameraContent.cameracurrent .camera_content a' ).on(
								'click',
								function () {
									dataLayer.push(
										{
											'event': 'openlab.click',
											'category': 'slider.link',
											'label': $( this ).text()
										}
									);

								}
							);
						}
					}
				);

				// Accessibility: patch camera.js play/pause controls for keyboard use.
				var $wrap      = $( '.camera_wrap' );
				var $playBtn   = $( '.camera_commands .camera_play', $wrap );
				var $stopBtn   = $( '.camera_commands .camera_stop', $wrap );

				$playBtn.attr( { tabindex: '0', role: 'button', 'aria-label': 'Play slideshow' } );
				$stopBtn.attr( { tabindex: '0', role: 'button', 'aria-label': 'Pause slideshow' } );

				$( '.camera_commands', $wrap ).on( 'keydown', '.camera_play, .camera_stop', function ( e ) {
					if ( e.which === 13 || e.which === 32 ) {
						e.preventDefault();
						$( this ).trigger( 'click' );
						$( '.camera_commands .camera_play:visible, .camera_commands .camera_stop:visible', $wrap ).focus();
					}
				} );

				// Accessibility: move prev/next into the pag column and patch for keyboard use.
				var $pag      = $( '.camera_pag', $wrap );
				var $prevBtn  = $( '.camera_prev', $wrap );
				var $nextBtn  = $( '.camera_next', $wrap );
				var $pagUl    = $( '.camera_pag_ul', $pag );

				$prevBtn.attr( { tabindex: '0', role: 'button', 'aria-label': 'Previous slide' } );
				$nextBtn.attr( { tabindex: '0', role: 'button', 'aria-label': 'Next slide' } );

				var $navGroup = $( '<div class="camera_nav_group"></div>' );
				$navGroup.append( $prevBtn ).append( $pagUl ).append( $nextBtn );
				$pag.prepend( $navGroup );

				$( '.camera_commands', $wrap ).appendTo( $pag );

				$pag.on( 'keydown', '.camera_prev, .camera_next', function ( e ) {
					if ( e.which === 13 || e.which === 32 ) {
						e.preventDefault();
						$( this ).trigger( 'click' );
					}
				} );
			}

			if ($( '#home-new-member-wrap' ).length) {
				OpenLab.utility.setUpNewMembersBox( false );
			}

		}
	);

	$( document ).ajaxComplete(
		function () {

			if ($( '.wpcf7' ).length && ! $( '.wpcf7-mail-sent-ok' ).length) {
				$( '.wpcf7-form-control-wrap' ).each(
					function () {
						var thisElem = $( this );
						if (thisElem.find( '.wpcf7-not-valid-tip' ).text()) {

							thisElem.remove( '.wpcf7-not-valid-tip' );

							var thisText    = 'Please enter your ' + thisElem.find( '.wpcf7-form-control' ).attr( 'name' );
							var newValidTip = '<div class="bp-template-notice error" style="display: none;"><p>' + thisText + '</p></div>';

							thisElem.prepend( newValidTip );
							thisElem.find( '.bp-template-notice.error' ).css( 'visiblity', 'visible' ).hide().fadeIn( 550 );

						}
					}
				);
			}
			if ($( '.wpcf7' ).length && $( '.wpcf7-mail-sent-ok' ).length) {
				$( '.wpcf7-form-control-wrap' ).each(
					function () {
						var thisElem = $( this );
						if (thisElem.find( '.bp-template-notice.error' )) {
							thisElem.remove( '.bp-template-notice.error' );
						}
					}
				);
			}

			OpenLab.utility.setUpItemList();
		}
	);

	/*this is for the homepage group list, so that cells in each row all have the same height
	 - there is a possiblity of doing this template-side, but requires extensive restructuring of the group list function*/
	function equal_row_height() {
		/*first we get the number of rows by finding the column with the greatest number of rows*/
		var $row_num = 0;
		$( '.activity-list' ).each(
			function () {
				var $row_check = $( this ).find( '.activity-item' ).length;

				if ($row_check > $row_num) {
					$row_num = $row_check;
				}
			}
		);

		//build a loop to iterate through each row
		var $i = 1;

		while ($i <= $row_num) {
			//check each cell in the row - find the one with the greatest height
			var $greatest_height = 0;

			$( '.row-' + $i ).each(
				function () {
					var $cell_height = $( this ).outerHeight();

					if ($cell_height > $greatest_height) {
						$greatest_height = $cell_height;
					}

				}
			);

			//now apply that height to the other cells in the row
			$( '.row-' + $i ).css( 'height', $greatest_height + 'px' );

			//iterate to next row
			$i++;
		}

		//there is an inline script that hides the lists from the user on load (just so the adjusment isn't jarring) - this will show the lists
		$( '.activity-list' ).css( 'visibility', 'visible' ).hide().fadeIn( 700 );

	}

	$( '#openlab-sort-my-groups' ).on( 'change', function( event ) {
		var url = new URL( window.location.href );
		var params = new window.URLSearchParams( window.location.search );

		// Create new sort param and update URL object.
		params.set( 'sort', event.target.value );
		url.search = params;

		// Reload page with new sort param.
		window.location = url.toString();
	} );

	// Disable the noindex checkbox when the Public radio is not selected.
	function updateNoindexCheckbox() {
		var disabled = ! $( '#blog-private1' ).is( ':checked' );
		$( '#blog-noindex' ).prop( 'disabled', disabled );
		$( 'label[for="blog-noindex"], #search-setting-note' ).toggleClass( 'blog-noindex-disabled', disabled );
	}

	$( document ).on( 'change', 'input[name="blog_public"]', updateNoindexCheckbox );
	updateNoindexCheckbox();

	// Same thing but for groups.
	function updateNoindexCheckboxGroups() {
		var disabled = ! $( '[name="group-status"][value="public"]' ).is( ':checked' );
		$( '#group-noindex' ).prop( 'disabled', disabled );
		$( '.group-block-robots-gloss' ).toggleClass( 'blog-noindex-disabled', disabled );
	}

	$( document ).on( 'change', 'input[name="group-status"]', updateNoindexCheckboxGroups );
	updateNoindexCheckboxGroups();

})( jQuery );
