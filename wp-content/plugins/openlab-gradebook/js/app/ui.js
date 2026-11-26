/**
 * Adds modal, tooltip, and dropdown behavior for the Gradebook app.
 *
 * The markup, classes, and timing are the same as Bootstrap 3's plugins, so
 * the styles in css/base.css apply: .modal.in, .modal-backdrop, .tooltip.top.in,
 * and .open on a dropdown's parent.
 */
define( [ 'jquery' ], function( $ ) {
	var MODAL_FADE = 300;
	var BACKDROP_FADE = 150;
	var TOOLTIP_FADE = 150;
	var TOGGLE = '[data-toggle="dropdown"]';
	var tooltipCount = 0;

	function later( ms, callback ) {
		if ( ms ) {
			setTimeout( callback, ms );
		} else {
			callback();
		}
	}

	function measureScrollbar() {
		var div = document.createElement( 'div' );
		div.className = 'modal-scrollbar-measure';
		document.body.appendChild( div );
		var width = div.offsetWidth - div.clientWidth;
		document.body.removeChild( div );
		return width;
	}

	/**
	 * Modal dialog. $el.modal( 'show' ) and $el.modal( 'hide' ) trigger
	 * 'shown.modal' and 'hidden.modal' on the element when the fade ends.
	 */
	function Modal( element ) {
		this.$element = $( element );
		this.$dialog = this.$element.find( '.modal-dialog' );
		this.$backdrop = null;
		this.isShown = false;
		this.ignoreBackdropClick = false;
	}

	Modal.prototype.show = function() {
		var self = this;
		var $body = $( document.body );
		var fade = this.$element.hasClass( 'fade' );

		if ( this.isShown ) {
			return;
		}
		this.isShown = true;

		this.bodyIsOverflowing = document.body.clientWidth < window.innerWidth;
		this.scrollbarWidth = measureScrollbar();
		this.originalBodyPad = document.body.style.paddingRight || '';
		if ( this.bodyIsOverflowing ) {
			$body.css( 'padding-right', parseInt( $body.css( 'padding-right' ) || 0, 10 ) + this.scrollbarWidth );
		}
		$body.addClass( 'modal-open' );

		this.$element
			.on( 'keydown.oplb-modal', function( e ) {
				if ( 27 === e.which ) {
					self.hide();
				}
			} )
			.on( 'click.oplb-modal', '[data-dismiss="modal"]', function() {
				self.hide();
			} )
			.on( 'click.oplb-modal', function( e ) {
				if ( self.ignoreBackdropClick ) {
					self.ignoreBackdropClick = false;
					return;
				}
				if ( e.target === e.currentTarget ) {
					self.hide();
				}
			} );

		// A drag that starts in the dialog and ends on the backdrop is not a backdrop click.
		this.$dialog.on( 'mousedown.oplb-modal', function() {
			self.$element.one( 'mouseup.oplb-modal', function( e ) {
				if ( $( e.target ).is( self.$element ) ) {
					self.ignoreBackdropClick = true;
				}
			} );
		} );

		$( window ).on( 'resize.oplb-modal', function() {
			self.adjustDialog();
		} );

		this.$backdrop = $( '<div class="modal-backdrop' + ( fade ? ' fade' : '' ) + '"></div>' ).appendTo( $body );
		this.$backdrop[ 0 ].offsetWidth; // Forces a reflow so the fade runs.
		this.$backdrop.addClass( 'in' );

		later( fade ? BACKDROP_FADE : 0, function() {
			if ( ! self.$element.parent().length ) {
				self.$element.appendTo( $body );
			}
			self.$element.show().scrollTop( 0 );
			self.adjustDialog();
			self.$element[ 0 ].offsetWidth;
			self.$element.addClass( 'in' );

			// Keeps focus inside the modal.
			$( document ).off( 'focusin.oplb-modal' ).on( 'focusin.oplb-modal', function( e ) {
				if ( self.$element[ 0 ] !== e.target && ! self.$element.has( e.target ).length ) {
					self.$element.trigger( 'focus' );
				}
			} );

			later( fade ? MODAL_FADE : 0, function() {
				self.$element.trigger( 'focus' ).trigger( 'shown.modal' );
			} );
		} );
	};

	Modal.prototype.hide = function() {
		var self = this;
		var fade = this.$element.hasClass( 'fade' );

		if ( ! this.isShown ) {
			return;
		}
		this.isShown = false;

		this.$element.off( '.oplb-modal' ).removeClass( 'in' );
		this.$dialog.off( '.oplb-modal' );
		$( window ).off( 'resize.oplb-modal' );
		$( document ).off( 'focusin.oplb-modal' );

		later( fade ? MODAL_FADE : 0, function() {
			var $backdrop = self.$backdrop;

			self.$element.hide();
			self.$backdrop = null;
			if ( $backdrop ) {
				$backdrop.removeClass( 'in' );
			}

			later( fade && $backdrop ? BACKDROP_FADE : 0, function() {
				if ( $backdrop ) {
					$backdrop.remove();
				}
				$( document.body ).removeClass( 'modal-open' ).css( 'padding-right', self.originalBodyPad );
				self.$element.css( { paddingLeft: '', paddingRight: '' } ).trigger( 'hidden.modal' );
			} );
		} );
	};

	Modal.prototype.adjustDialog = function() {
		var modalIsOverflowing = this.$element[ 0 ].scrollHeight > document.documentElement.clientHeight;

		this.$element.css( {
			paddingLeft: ! this.bodyIsOverflowing && modalIsOverflowing ? this.scrollbarWidth : '',
			paddingRight: this.bodyIsOverflowing && ! modalIsOverflowing ? this.scrollbarWidth : '',
		} );
	};

	$.fn.modal = function( action ) {
		return this.each( function() {
			var $this = $( this );
			var modal = $this.data( 'oplb-modal' );

			if ( ! modal ) {
				modal = new Modal( this );
				$this.data( 'oplb-modal', modal );
			}
			if ( 'hide' === action ) {
				modal.hide();
			} else {
				modal.show();
			}
		} );
	};

	/**
	 * Tooltip above an element, from its title attribute. The title moves to
	 * data-original-title so the browser does not show its own tooltip;
	 * $el.tooltip( 'fixTitle' ) moves it again after the title changes.
	 */
	function Tooltip( element ) {
		var self = this;

		this.$element = $( element );
		this.$tip = null;
		this.inState = { hover: false, focus: false };
		this.fixTitle();

		this.$element
			.on( 'mouseenter.oplb-tooltip focusin.oplb-tooltip', function( e ) {
				self.inState[ 'focusin' === e.type ? 'focus' : 'hover' ] = true;
				self.show();
			} )
			.on( 'mouseleave.oplb-tooltip focusout.oplb-tooltip', function( e ) {
				self.inState[ 'focusout' === e.type ? 'focus' : 'hover' ] = false;
				if ( ! self.inState.hover && ! self.inState.focus ) {
					self.hide();
				}
			} );
	}

	Tooltip.prototype.fixTitle = function() {
		var $e = this.$element;

		if ( $e.attr( 'title' ) || 'string' !== typeof $e.attr( 'data-original-title' ) ) {
			$e.attr( 'data-original-title', $e.attr( 'title' ) || '' ).attr( 'title', '' );
		}
	};

	/**
	 * Returns the element's box: size from the viewport, position from the document.
	 */
	function boxOf( $el ) {
		var rect = $el[ 0 ].getBoundingClientRect();
		var offset = $el.offset();

		return { top: offset.top, left: offset.left, width: rect.width, height: rect.height };
	}

	Tooltip.prototype.show = function() {
		var title = this.$element.attr( 'data-original-title' );
		var $tip;
		var box;
		var width;
		var height;
		var offset;
		var actualWidth;
		var actualHeight;
		var delta = 0;
		var bodyRight;

		if ( ! title || ! $.contains( document.documentElement, this.$element[ 0 ] ) ) {
			return;
		}
		if ( this.$tip && this.$tip.hasClass( 'in' ) && this.$tip.parent().length ) {
			clearTimeout( this.hideTimer );
			return;
		}
		clearTimeout( this.hideTimer );

		if ( ! this.$tip ) {
			this.$tip = $( '<div class="tooltip" role="tooltip"><div class="tooltip-arrow"></div><div class="tooltip-inner"></div></div>' );
		}
		$tip = this.$tip;
		$tip.find( '.tooltip-inner' ).text( title );
		$tip.removeClass( 'fade in top bottom left right' ).attr( 'id', 'tooltip' + ( ++tooltipCount ) );
		this.$element.attr( 'aria-describedby', $tip.attr( 'id' ) );

		$tip.addClass( 'fade top' ).detach().css( { top: 0, left: 0, display: 'block' } ).insertAfter( this.$element );

		box = boxOf( this.$element );
		width = $tip[ 0 ].offsetWidth;
		height = $tip[ 0 ].offsetHeight;
		offset = {
			top: box.top - height + ( parseInt( $tip.css( 'margin-top' ), 10 ) || 0 ),
			left: box.left + box.width / 2 - width / 2 + ( parseInt( $tip.css( 'margin-left' ), 10 ) || 0 ),
		};

		$.offset.setOffset( $tip[ 0 ], $.extend( {
			using: function( props ) {
				$tip.css( { top: Math.round( props.top ), left: Math.round( props.left ) } );
			},
		}, offset ), 0 );
		$tip.addClass( 'in' );

		actualWidth = $tip[ 0 ].offsetWidth;
		actualHeight = $tip[ 0 ].offsetHeight;
		if ( actualHeight !== height ) {
			offset.top = offset.top + height - actualHeight;
		}

		// Keeps the tooltip inside the page and moves the arrow to stay on the element.
		bodyRight = document.body.getBoundingClientRect().right;
		if ( offset.left < 0 ) {
			delta = -offset.left;
		} else if ( offset.left + actualWidth > bodyRight ) {
			delta = $( window ).width() - ( offset.left + actualWidth );
		}
		offset.left += delta;
		$tip.offset( offset );
		$tip.find( '.tooltip-arrow' )
			.css( 'left', 50 * ( 1 - ( delta * 2 - width + actualWidth ) / $tip[ 0 ].offsetWidth ) + '%' )
			.css( 'top', '' );
	};

	Tooltip.prototype.hide = function() {
		var self = this;
		var $tip = this.$tip;

		if ( ! $tip ) {
			return;
		}
		$tip.removeClass( 'in' );
		clearTimeout( this.hideTimer );
		this.hideTimer = setTimeout( function() {
			$tip.detach();
			self.$element.removeAttr( 'aria-describedby' );
		}, TOOLTIP_FADE );
	};

	$.fn.tooltip = function( action ) {
		return this.each( function() {
			var $this = $( this );
			var tooltip = $this.data( 'oplb-tooltip' );

			if ( ! tooltip ) {
				tooltip = new Tooltip( this );
				$this.data( 'oplb-tooltip', tooltip );
			}
			if ( 'fixTitle' === action ) {
				tooltip.fixTitle();
			}
		} );
	};

	/**
	 * Dropdown menus: a [data-toggle="dropdown"] button opens the .dropdown-menu
	 * beside it by adding .open to their parent.
	 */
	function parentOf( $toggle ) {
		var selector = $toggle.attr( 'data-target' );
		var $parent = selector ? $( selector ) : $();

		return $parent.length ? $parent : $toggle.parent();
	}

	function closeMenus( e ) {
		if ( e && 3 === e.which ) {
			return;
		}
		$( TOGGLE ).each( function() {
			var $toggle = $( this );
			var $parent = parentOf( $toggle );

			if ( ! $parent.hasClass( 'open' ) ) {
				return;
			}
			if ( e && 'click' === e.type && /input|textarea/i.test( e.target.tagName ) && $.contains( $parent[ 0 ], e.target ) ) {
				return;
			}
			$toggle.attr( 'aria-expanded', 'false' );
			$parent.removeClass( 'open' );
		} );
	}

	function toggleMenu() {
		var $toggle = $( this );
		var $parent;
		var isOpen;

		if ( $toggle.is( '.disabled, :disabled' ) ) {
			return;
		}
		$parent = parentOf( $toggle );
		isOpen = $parent.hasClass( 'open' );
		closeMenus();
		if ( ! isOpen ) {
			$toggle.trigger( 'focus' ).attr( 'aria-expanded', 'true' );
			$parent.addClass( 'open' );
		}
		return false;
	}

	function menuKeydown( e ) {
		var $this = $( this );
		var $parent;
		var isOpen;
		var $items;
		var index;

		// Up, down, Escape, and space; typing in a field keeps its keys.
		if ( ! /(38|40|27|32)/.test( e.which ) || /input|textarea/i.test( e.target.tagName ) ) {
			return;
		}
		e.preventDefault();
		e.stopPropagation();
		if ( $this.is( '.disabled, :disabled' ) ) {
			return;
		}
		$parent = parentOf( $this );
		isOpen = $parent.hasClass( 'open' );

		if ( ( ! isOpen && 27 !== e.which ) || ( isOpen && 27 === e.which ) ) {
			if ( 27 === e.which ) {
				$parent.find( TOGGLE ).trigger( 'focus' );
			}
			return $this.trigger( 'click' );
		}

		$items = $parent.find( '.dropdown-menu li:not(.disabled):visible a' );
		if ( ! $items.length ) {
			return;
		}
		index = $items.index( e.target );
		if ( 38 === e.which && index > 0 ) {
			index--;
		}
		if ( 40 === e.which && index < $items.length - 1 ) {
			index++;
		}
		if ( index < 0 ) {
			index = 0;
		}
		$items.eq( index ).trigger( 'focus' );
	}

	$( document )
		.on( 'click.oplb-dropdown', closeMenus )
		.on( 'click.oplb-dropdown', '.dropdown form', function( e ) {
			e.stopPropagation();
		} )
		.on( 'click.oplb-dropdown', TOGGLE, toggleMenu )
		.on( 'keydown.oplb-dropdown', TOGGLE, menuKeydown )
		.on( 'keydown.oplb-dropdown', '.dropdown-menu', menuKeydown );

	return {};
} );
