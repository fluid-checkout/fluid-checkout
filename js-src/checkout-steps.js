/**
 * Manage checkout steps state.
 *
 * DEPENDS ON:
 * - jQuery // Interact with WooCommerce events
 */
(function (root, factory) {
	if ( typeof define === 'function' && define.amd ) {
		define([], factory(root));
	} else if ( typeof exports === 'object' ) {
		module.exports = factory(root);
	} else {
		root.CheckoutSteps = factory(root);
	}
})(typeof global !== 'undefined' ? global : this.window || this.global, function (root) {

	'use strict';

	var $ = jQuery;
	var _hasJQuery = ( $ != null );

	var _hasInitialized = false;
	var _publicMethods = {};
	var _settings = {
		bodyClass: 'has-fc-checkout-steps',
		bodyClassActiveStepPattern: 'fc-checkout-step--active-{ID}',

		isMultistepLayout: 'yes',
		maybeDisablePlaceOrderButton: 'yes',

		wrapperSelector: '.fc-wrapper',

		progressBarSelector: '.fc-progress-bar',
		progressBarCurrentSelector: '.fc-progress-bar__current-step',
		progressBarItemSelector: '.fc-progress-bar__step',

		stepsWrapperSelector: '.fc-checkout-steps',
		stepSelector: '.fc-checkout-step',
		currentStepSelector: '[data-step-current]',
		lastStepSelector: '[data-step-last]',
		nextStepSelector: '[data-step-current] ~ .fc-checkout-step',
		nextStepButtonSelector: '[data-step-next]',

		checkoutFormSelector: 'form.checkout',
		fieldSubmitFormSelector: 'input[type="text"], input[type="checkbox"], input[type="color"], input[type="date"], input[type="datetime"], input[type="datetime-local"], input[type="email"], input[type="file"], input[type="image"], input[type="month"], input[type="number"], input[type="password"], input[type="radio"], input[type="search"], input[type="tel"], input[type="time"], input[type="url"], input[type="week"]',

		substepSelector: '.fc-step__substep',
		substepTextContentSelector: '.fc-step__substep-text-content',
		substepFieldsSelector: '.fc-step__substep-fields',
		substepTextSelector: '.fc-step__substep-text',
		substepEditButtonSelector: '[data-step-edit]',
		substepSaveButtonSelector: '[data-step-save]',

		stepCompleteSelector: '[data-step-complete]',
		stepCompleteAttribute: 'data-step-complete',
		stepCurrentAttribute: 'data-step-current',
		stepIndexAttribute: 'data-step-index',
		stepIdAttribute: 'data-step-id',

		isEditingClass: 'is-editing',
		isLoadingClass: 'is-loading',
		isCurrentClass: 'is-current',
		ariaCurrentAttribute: 'aria-current',
		ariaCurrentValue: 'step',
		isCompleteClass: 'is-complete',
		isHiddenClass: 'fc-hidden',
		stepNextIncompleteClass: 'fc-checkout-step--next-step-incomplete',
		stepBeforeCurrentClass: 'fc-checkout-step--before-current-step',
		currentStepClassTemplate: 'fc-checkout-step-current--##STEP_ID##',
		currentLastStepClass: 'fc-checkout-step-current-last',

		stepActionsSelector: '.fc-step__actions',
		stepVisibleAttribute: 'data-step-visible',
		stepProceedLabelAttribute: 'data-step-proceed-label',
		stepFirstAttribute: 'data-step-first',
		stepLastAttribute: 'data-step-last',
		stepCountAttribute: 'data-step-count',
		stepCountTotalSelector: '.fc-progress-bar__total-steps',
		progressBarStepsContainerSelector: '.fc-progress-bar__steps',

		substepEditableStateFieldSelector: '.fc-substep-editable-state[type="hidden"]',
		substepEditableStateAttribute: 'data-substep-editable',
		substepVisibleStateFieldSelector: '.fc-substep-visible-state[type="hidden"]',
		substepVisibleStateAttribute: 'data-substep-visible',
		substepFirstAttribute: 'data-substep-first',
		substepLastAttribute: 'data-substep-last',
		substepExpandedStateFieldSelector: '.fc-substep-expanded-state[type="hidden"]',

		invalidFieldRowSelector: '.woocommerce-invalid .input-text, .woocommerce-invalid select, .woocommerce-invalid input[type="radio"], .woocommerce-invalid input[type="checkbox"]',
		invalidRowSelector: '.woocommerce-invalid.form-row, .woocommerce-invalid.shipping-method__package',
		invalidFocusDelay: 100,

		enablePlaceOrderMove: 'yes',
		placeOrderButtonSelector: '.fc-place-order-button',
		placeOrderSkipMoveSelector: '.has-place-order--below_order_summary',
		placeOrderSectionMainSelector: '.fc-place-order__section--main',
		placeOrderPlaceholderMainSelector: '.fc-inside .fc-place-order__section-placeholder',
		placeOrderPlaceholderSidebarSelector: '.fc-sidebar .fc-place-order__section-placeholder',
		placeOrderRefreshRate: 50,

		enableOrderSummaryTableMove: 'yes',
		orderSummaryTableSelector: '#order_review',
		orderSummaryTableSkipMoveSelector: '.has-order-summary-position--site_header',
		orderSummaryForceMoveSelector: '.has-checkout-column-layout--one_column',
		orderSummaryTablePlaceholderMainSelector: '.fc-order-review-table__placeholder--main',
		orderSummaryTablePlaceholderExtraSelector: '.fc-order-review-table__placeholder--extra',
		orderSummaryTableRefreshRate: 50,
	}
	var _resizeObservers = [];



	/**
	 * METHODS
	 */



	/**
	 * Change scroll position to top of the element after the sticky elements.
	 *
	 * @param   HTMLElement  element      The element of to scroll to.
	 */
	var scrollToElement = function( element ) {
		// Bail if step element not provided
		if ( ! element ) { return; }

		// Bail if FCUtils is not available
		if ( ! window.FCUtils && 'function' === typeof FCUtils.scrollToElement ) { return; }

		FCUtils.scrollToElement( element, _settings.progressBarSelector );
	}

	/**
	 * Wait for the element to be in the viewport and then focus it.
	 * Runs recursively until the element is in the viewport, then focuses it.
	 *
	 * @param   HTMLElement  element  Element to check and focus.
	 */
	var waitForElementInViewportThenFocus = function( element ) {
		// Bail if the field was removed (e.g. after a fragment refresh)
		if ( ! element || ! document.body.contains( element ) ) { return; }

		// Get element bounding client rect
		var rect = element.getBoundingClientRect();
		var inView = (
			rect.top >= 0 &&
			rect.bottom <= ( window.innerHeight || document.documentElement.clientHeight )
		);

		// Check if element is in viewport
		if ( inView ) {
			setTimeout( function() {
				// Bail if the field disappeared while waiting
				if ( ! element || ! document.body.contains( element ) ) { return; }
				element.focus();
			}, _settings.invalidFocusDelay );
		}
		// Otherwise keep waiting
		else {
			requestAnimationFrame( function() {
				waitForElementInViewportThenFocus( element );
			} );
		}
	};

	/**
	 * Maybe scroll to the first invalid row, then focus its first invalid field when there is one.
	 *
	 * @param   HTMLElement  containerElement  Container element to search within.
	 */
	var maybeScrollToFirstInvalidRow = function( containerElement ) {
		// Bail if container element not provided
		if ( ! containerElement ) { return; }

		// Get the first invalid row
		var firstInvalidRow = containerElement.querySelector( _settings.invalidRowSelector );

		// Bail if no invalid row found
		if ( ! firstInvalidRow ) { return; }

		// Scroll to the first invalid row
		scrollToElement( firstInvalidRow );

		// Get the first invalid field of the row
		var firstInvalidField = firstInvalidRow.querySelector( _settings.invalidFieldRowSelector );

		// Maybe focus the invalid field, as some rows only contain fields that cannot be focused
		if ( firstInvalidField ) {
			waitForElementInViewportThenFocus( firstInvalidField );
		}
	};



	/**
	 * Get all step elements.
	 *
	 * @return  Array  List of step elements.
	 */
	var getAllSteps = function() {
		var stepsWrapper = document.querySelector( _settings.stepsWrapperSelector );

		// Bail if steps wrapper not found, returns empty `Array`.
		if ( ! stepsWrapper ) { return []; }

		return Array.from( stepsWrapper.querySelectorAll( _settings.stepSelector ) );
	}



	/**
	 * Check whether the step related to the element is complete.
	 * 
	 * @param  {HTMLElement}  element   Element to check. It can the the step element, a substep element or any child of the step.
	 * 
	 * @return {Boolean}                Whether the step is complete.
	 */
	var isStepComplete = function( element ) {
		return null !== element.closest( _settings.stepCompleteSelector );
	}



	/**
	 * Expand the substep fields for edition, and collapse the substep values in text format.
	 *
	 * @param   HTMLElement  substepElement  Substep element to change the state of.
	 * @param   Boolean      withTransition  Whether to use transitions between states. Defaults to `true`.
	 * @param   Boolean      withFocus       Whether to set the focus to the field when expanding. Cannot be used with `withTransition = true`. Defaults to `true`.
	 */
	var expandSubstepEdit = function( substepElement, withTransition, withFocus ) {
		// Bail if substep element not valid
		if ( ! substepElement ) { return; }

		// Get substep collapsible elements
		var substepFieldsElement = substepElement.querySelector( _settings.substepFieldsSelector );
		var substepTextElement = substepElement.querySelector( _settings.substepTextSelector );

		// Change expanded/collapsed states for the fields and text blocks
		CollapsibleBlock.expand( substepFieldsElement, withTransition, withFocus );
		CollapsibleBlock.collapse( substepTextElement, withTransition );

		// Add editing class to the substep element
		substepElement.classList.add( _settings.isEditingClass );
	}

	/**
	 * Collapse the substep fields, and expand the substep values in text format for review.
	 *
	 * @param   HTMLElement  substepElement  Substep element to change the state of.
	 * @param   Boolean      withTransition  Whether to use transitions between states. Defaults to `true`.
	 * @param   Boolean      withFocus       Whether to set the focus to the field when expanding. Cannot be used with `withTransition = true`. Defaults to `true`.
	 */
	var collapseSubstepEdit = function( substepElement, withTransition, withFocus ) {
		// Bail if substep element not valid
		if ( ! substepElement ) { return; }

		// Maybe set to skip scrolling to the substep element
		// if the substep is already collapsed.
		var shouldScroll = true;
		if ( ! substepElement.classList.contains( _settings.isEditingClass ) ) {
			shouldScroll = false;
		}

		// Get substep collapsible elements
		var substepFieldsElement = substepElement.querySelector( _settings.substepFieldsSelector );
		var substepTextElement = substepElement.querySelector( _settings.substepTextSelector );

		// Change expanded/collapsed states for the fields and text blocks
		CollapsibleBlock.collapse( substepFieldsElement, withTransition );
		CollapsibleBlock.expand( substepTextElement, withTransition, withFocus );

		// Remove editing class from the substep element
		substepElement.classList.remove( _settings.isEditingClass );

		// Focus on the substep edit button
		var editbutton = substepElement.querySelector( _settings.substepEditButtonSelector );
		if ( editbutton ) {
			editbutton.focus();
		}

		// Maybe change scroll position after collapsing substep
		if ( shouldScroll ) {
			scrollToElement( substepElement );
		}
	}

	/**
	 * Maybe set focus to the first focusable element that is visible inside the provided element.
	 *
	 * @param   {[type]}  element  [element description]
	 *
	 * @return  {[type]}           [return description]
	 */
	var maybeFocusFirstElement = function( element ) {
		// Get first focusable element that is visible
		var focusElement = null;
		var focusableElements = window.FCUtils && Array.from( FCUtils.getFocusableElements( element ) );
		for ( var i = 0; i < focusableElements.length; i++ ) {
			var focusableElement = focusableElements[i];
			if ( FCUtils.isElementVisible( focusableElement ) ) {
				focusElement = focusableElement;
				break;
			}
		}

		// Set focus
		if ( focusElement ) {
			focusElement.focus();
		}
	}



	/**
	 * Use the same method that WooCommerce uses to block other parts of the checkout form while updating.
	 * The UI is unblocked by the WooCommerce `checkout.js` script (which is replaced with a modified version but keeps the same behavior)
	 * using the checkout fragment selector, then unblocking after the checkout update is completed.
	 *
	 * @param   HTMLElement  element  Element to block the UI and show the loading indicator.
	 */
	var blockUI = function( element ) {
		if ( _hasJQuery ) {
			$( element ).block( {
				message: null,
				overlayCSS: {
					background: '#fff',
					opacity: 0.6
				}
			} );
		}
	}



	/**
	 * Maybe remove `is-loading` class from fragments after checkout update.
	 *
	 * @param   Event  _event  An unused `jQuery.Event` object.
	 * @param   Array  data   The updated checkout data.
	 */
	var maybeRemoveFragmentsLoadingClass = function( _event, data ) {
		// Iterate fragments
		if ( data && data.fragments ) {
			for ( var key in data.fragments ) {
				// Try to get the target fragment element
				var framentElement = document.querySelector( key );
				if ( framentElement ) {
					// Remove `is-loading` class from the fragment element
					framentElement.classList.remove( _settings.isLoadingClass );
				}
			}
		}
	}



	/**
	 * Collapse the substep fields, and expand the substep values in text format for review.
	 *
	 * @param   HTMLElement  substepElement  Substep element to change the state of.
	 */
	var maybeSaveSubstep = function( substepElement ) {
		// Bail if editButton not valid
		if ( ! substepElement ) { return; }

		// Maybe validate fields
		if ( window.CheckoutValidation && ! CheckoutValidation.validateAllFields( substepElement ) ) {
			maybeScrollToFirstInvalidRow( substepElement );

			// Bail when substep has invalid fields
			return;
		}

		// Collapse substep fields and display step in text format
		collapseSubstepEdit( substepElement );

		// Update checkout
		if ( _hasJQuery ) {
			// Get text content element, then block IU
			var contentElement = substepElement.querySelector( _settings.substepTextContentSelector );
			blockUI( contentElement );

			// Remove messages prior to updating
			$( '.woocommerce-error, .woocommerce-message' ).remove();

			// Trigger update checkout
			$( document.body ).trigger( 'update_checkout' );
		}
	}



	/**
	 * Set progress bar item visibility state.
	 *
	 * @param   HTMLElement  progressBarItem  Progress bar item element.
	 * @param   boolean      isVisible        Whether the progress bar item should be visible.
	 */
	var setProgressBarItemVisibility = function( progressBarItem, isVisible ) {
		// Define visible state value
		var visibleValue = isVisible ? 'yes' : 'no';

		// Set visible state attribute
		progressBarItem.setAttribute( _settings.stepVisibleAttribute, visibleValue );

		// Handle visible state
		if ( isVisible ) {
			progressBarItem.classList.remove( _settings.isHiddenClass );
		}
		// Handle hidden state
		else {
			progressBarItem.classList.add( _settings.isHiddenClass );
			progressBarItem.classList.remove( _settings.isCurrentClass );
			progressBarItem.classList.remove( _settings.isCompleteClass );
			progressBarItem.removeAttribute( _settings.ariaCurrentAttribute );
		}
	}



	/**
	 * Update the progress bar state.
	 */
	var updateProgressBar = function() {
		// Get current step
		var currentStepElement = document.querySelector( _settings.currentStepSelector );

		// Bail if no current step was found
		if ( ! currentStepElement ) { return; }

		// Get the step to set as current on the progress bar.
		// The progress bar goes back to the first visible incomplete step, while the steps sections do not.
		var progressBarStepElement = getFirstVisibleIncompleteStep() || currentStepElement;

		// Get index of the current step
		var currentStepIndex = parseInt( progressBarStepElement.getAttribute( _settings.stepIndexAttribute ) );
		currentStepIndex = isNaN( currentStepIndex ) ? -1 : currentStepIndex;

		// Get progress bar items
		var progressBarElement = document.querySelector( _settings.progressBarSelector )

		// Bail if progress bar element not found
		if ( ! progressBarElement ) { return; }

		var progressBarItems = progressBarElement.querySelectorAll( _settings.progressBarItemSelector );

		// Update progress bar items status
		for ( var i = 0; i < progressBarItems.length; i++ ) {
			var bar = progressBarItems[ i ];
			var isBarVisible = 'no' !== bar.getAttribute( _settings.stepVisibleAttribute );

			// Skip hidden progress bar items
			if ( ! isBarVisible ) {
				setProgressBarItemVisibility( bar, false );
				continue;
			}

			// Remove hidden class from the progress bar item
			bar.classList.remove( _settings.isHiddenClass );

			// Get step index of the progress bar item
			var stepIndex = parseInt( bar.getAttribute( _settings.stepIndexAttribute ) );
			stepIndex = isNaN( stepIndex ) ? -1 : stepIndex;

			// Handle `current` status using toggle method
			var isCurrentStep = stepIndex == currentStepIndex;
			bar.classList.toggle( _settings.isCurrentClass, isCurrentStep );

			// Expose the current step to assistive technology
			if ( isCurrentStep ) {
				bar.setAttribute( _settings.ariaCurrentAttribute, _settings.ariaCurrentValue );
			}
			else {
				bar.removeAttribute( _settings.ariaCurrentAttribute );
			}

			// Toggle `complete` state based on the step index
			bar.classList.toggle( _settings.isCompleteClass, stepIndex < currentStepIndex );
		}

		// Get only visible progress bar items
		var visibleProgressBarItems = Array.from( progressBarItems ).filter( function( bar ) { return 'no' !== bar.getAttribute( _settings.stepVisibleAttribute ); } );

		// Iterate through visible steps and calculate current step number
		var currentStepValue = 1;
		for ( var i = 0; i < visibleProgressBarItems.length; i++ ) {
			// Get step index of the progress bar item
			var stepIndex = parseInt( visibleProgressBarItems[ i ].getAttribute( _settings.stepIndexAttribute ) );

			// Count visible steps up to and including the current step
			if ( stepIndex <= currentStepIndex ) {
				currentStepValue = i + 1;
			}
		}

		// Change value of the current step text indicator
		var currentStepTextElement = progressBarElement.querySelector( _settings.progressBarCurrentSelector );
		if ( currentStepTextElement ) {
			currentStepTextElement.innerText = currentStepValue;
		}
	}



	/**
	 * Collapse the substep fields, and expand the substep values in text format for review.
	 *
	 * @param   HTMLElement  substepElement  Substep element to change the state of.
	 */
	var maybeProceedNextStep = function( stepElement ) {
		// Bail if editButton not valid
		if ( ! stepElement ) { return; }

		// Maybe validate fields
		if ( window.CheckoutValidation && ! CheckoutValidation.validateAllFields( stepElement ) ) {
			maybeScrollToFirstInvalidRow( stepElement );

			// Bail when any substep has invalid fields
			return;
		}

		// Get next visible step, and set it as current
		var nextStepElement = getNextVisibleStep( stepElement );

		// Bail if there is no next visible step
		if ( ! nextStepElement ) { return; }

		// Set `current` to the next step
		nextStepElement.setAttribute( _settings.stepCurrentAttribute, '' );

		// Set previous step as complete
		stepElement.setAttribute( _settings.stepCompleteAttribute, '' );

		// Collapse substeps fields and display step in text format
		var substepElements = stepElement.querySelectorAll( _settings.substepSelector );
		for ( var i = 0; i < substepElements.length; i++ ) {
			var substepElement = substepElements[i];

			// Get text content element, then block IU
			var contentElement = substepElement.querySelector( _settings.substepTextContentSelector );
			if ( contentElement ) {
				contentElement.classList.add( _settings.isLoadingClass );
				blockUI( contentElement );
			}

			// Collapse substep
			collapseSubstepEdit( substepElement );
		}

		// Unset `current` from the step that is closing
		// (needs to run after setting the next step as the current one)
		stepElement.removeAttribute( _settings.stepCurrentAttribute );

		// Remove `next-step-incomplete` class from previous steps
		var allSteps = getAllSteps();
		var stepIndex = allSteps.indexOf( stepElement );
		for ( var i = 0; i < allSteps.length; i++ ) {
			if ( i < stepIndex ) {
				var step = allSteps[i];
				step.classList.remove( _settings.stepNextIncompleteClass );
			}
		}

		// Update progress bar
		updateProgressBar();

		// Update class for steps before the current step
		updateStepBeforeCurrentClass();

		// Maybe set focus to the first focusable element that is visible in the next step
		maybeFocusFirstElement( nextStepElement );

		// Change scroll position after moving to next step
		scrollToElement( stepElement );

		// Trigger update checkout
		if ( _hasJQuery ) {
			$( document.body ).trigger( 'update_checkout' );
		}
	}



	/**
	 * Check if a step has any visible substeps.
	 *
	 * @param   HTMLElement  stepElement  The step element to check.
	 *
	 * @return  Boolean                   Whether the step has at least one visible substep.
	 */
	var hasVisibleSubsteps = function( stepElement ) {
		// Initialize variables
		var _hasVisibleSubsteps = false;

		// Get substeps of the step
		var substeps = stepElement.querySelectorAll( _settings.substepSelector );

		// Return true if step has no substeps (e.g. payment step)
		if ( substeps.length === 0 ) { return true; }

		// Iterate through substeps
		for ( var i = 0; i < substeps.length; i++ ) {
			// Skip if substep is not visible
			if ( 'no' === substeps[ i ].getAttribute( _settings.substepVisibleStateAttribute ) ) { continue; }

			// Set flag to true
			_hasVisibleSubsteps = true;
			break;
		}

		return _hasVisibleSubsteps;
	}

	/**
	 * Get the next visible step after the given step element.
	 *
	 * @param   HTMLElement  stepElement  The step element to start searching from.
	 *
	 * @return  HTMLElement|null          The next visible step element, or `null` if not found.
	 */
	var getNextVisibleStep = function( stepElement ) {
		// Initialize variables
		var nextVisibleStep = null;
		var allSteps = getAllSteps();

		// Bail if no steps found
		if ( allSteps.length === 0 ) { return null; }

		// Get index of the step element
		var stepIndex = allSteps.indexOf( stepElement );

		// Bail if step index not found for the given step element
		if ( -1 === stepIndex ) { return null; }

		// Iterate forward through steps after the given step
		for ( var i = stepIndex + 1; i < allSteps.length; i++ ) {
			// Skip if step is not visible
			if ( 'no' === allSteps[ i ].getAttribute( _settings.stepVisibleAttribute ) ) { continue; }

			// Set next visible step
			nextVisibleStep = allSteps[ i ];
			break;
		}

		return nextVisibleStep;
	}

	/**
	 * Get the previous visible step before the given step element.
	 *
	 * @param   HTMLElement  stepElement  The step element to start searching from.
	 *
	 * @return  HTMLElement|null          The previous visible step element, or `null` if not found.
	 */
	var getPreviousVisibleStep = function( stepElement ) {
		// Initialize variables
		var previousVisibleStep = null;
		var allSteps = getAllSteps();

		// Bail if no steps found
		if ( allSteps.length === 0 ) { return null; }

		// Get index of the step element
		var stepIndex = allSteps.indexOf( stepElement );

		// Bail if step index not found for the given step element
		if ( -1 === stepIndex ) { return null; }

		// Iterate backward through steps
		for ( var i = stepIndex - 1; i >= 0; i-- ) {
			// Skip if step is not visible
			if ( 'no' === allSteps[ i ].getAttribute( _settings.stepVisibleAttribute ) ) { continue; }

			// Get previous visible step
			previousVisibleStep = allSteps[ i ];
			break;
		}

		return previousVisibleStep;
	}

	/**
	 * Get the first visible step that is not complete.
	 *
	 * @return  HTMLElement|null  The first visible incomplete step element, or `null` if not found.
	 */
	var getFirstVisibleIncompleteStep = function() {
		// Initialize variables
		var firstIncompleteStep = null;
		var allSteps = getAllSteps();

		// Iterate through steps
		for ( var i = 0; i < allSteps.length; i++ ) {
			// Skip if step is not visible or is complete
			if ( 'no' === allSteps[ i ].getAttribute( _settings.stepVisibleAttribute ) || isStepComplete( allSteps[ i ] ) ) { continue; }

			// Set first incomplete step
			firstIncompleteStep = allSteps[ i ];
			break;
		}

		return firstIncompleteStep;
	}

	/**
	 * Check whether the step is positioned before the current step.
	 *
	 * @param   HTMLElement  stepElement  The step element to check.
	 *
	 * @return  Boolean                   Whether the step is positioned before the current step.
	 */
	var isStepBeforeCurrentStep = function( stepElement ) {
		// Get current step
		var currentStepElement = document.querySelector( _settings.currentStepSelector );

		// Bail if step or current step not found
		if ( ! stepElement || ! currentStepElement ) { return false; }

		// Get step positions
		var allSteps = getAllSteps();
		var stepIndex = allSteps.indexOf( stepElement );
		var currentStepIndex = allSteps.indexOf( currentStepElement );

		// Bail if any of the steps was not found in the steps list
		if ( -1 === stepIndex || -1 === currentStepIndex ) { return false; }

		return stepIndex < currentStepIndex;
	}



	/**
	 * Update the class of the steps positioned before the current step.
	 */
	var updateStepBeforeCurrentClass = function() {
		var allSteps = getAllSteps();

		// Iterate steps to toggle the class
		for ( var i = 0; i < allSteps.length; i++ ) {
			allSteps[ i ].classList.toggle( _settings.stepBeforeCurrentClass, isStepBeforeCurrentStep( allSteps[ i ] ) );
		}
	}

	/**
	 * Update step visibility based on substep visibility state.
	 *
	 * @param   Event  _event  Unused `jQuery.Event` object.
	 * @param   Array  _data   Unused updated checkout data.
	 */
	var maybeChangeStepVisibility = function( _event, _data ) {
		var allSteps = getAllSteps();
		var visibleSteps = [];

		// Bail if no steps found
		if ( allSteps.length === 0 ) { return; }

		// Iterate through steps to update their visibility and collect visible steps
		for ( var i = 0; i < allSteps.length; i++ ) {
			var stepElement = allSteps[ i ];
			var stepId = stepElement.getAttribute( _settings.stepIdAttribute );
			var progressBarItem = document.querySelector( _settings.progressBarItemSelector + '[' + _settings.stepIdAttribute + '="' + stepId + '"]' );

			// Get step visibility status
			var isVisible = hasVisibleSubsteps( stepElement );
			var visibleValue = isVisible ? 'yes' : 'no';

			// Set step visibility attribute
			stepElement.setAttribute( _settings.stepVisibleAttribute, visibleValue );

			// Reset first/last step attributes
			stepElement.removeAttribute( _settings.stepFirstAttribute );
			stepElement.removeAttribute( _settings.stepLastAttribute );

			// Collect visible steps
			if ( isVisible ) {
				visibleSteps.push( stepElement );
			}

			// Update corresponding progress bar item visibility
			if ( progressBarItem ) {
				setProgressBarItemVisibility( progressBarItem, isVisible );
			}
		}

		// Set first/last step attributes on visible steps only
		if ( visibleSteps.length > 0 ) {
			visibleSteps[ 0 ].setAttribute( _settings.stepFirstAttribute, '' );
			visibleSteps[ visibleSteps.length - 1 ].setAttribute( _settings.stepLastAttribute, '' );
		}

		// Update step count on progress bar container to reflect only visible steps
		var progressBarStepsContainer = document.querySelector( _settings.progressBarStepsContainerSelector );
		if ( progressBarStepsContainer ) {
			progressBarStepsContainer.setAttribute( _settings.stepCountAttribute, visibleSteps.length );
		}

		// Update total steps count text element
		var totalStepsElement = document.querySelector( _settings.stepCountTotalSelector );
		if ( totalStepsElement ) {
			totalStepsElement.innerText = visibleSteps.length;
		}

		// Iterate through steps to update proceed button labels and visibility for each step
		for ( var i = 0; i < allSteps.length; i++ ) {
			var stepElement = allSteps[ i ];
			var nextStepButton = stepElement.querySelector( _settings.nextStepButtonSelector );

			// Skip hidden steps and steps with no proceed button
			if ( 'no' === stepElement.getAttribute( _settings.stepVisibleAttribute ) || ! nextStepButton ) { continue; }

			// Get step actions container
			var stepActions = nextStepButton.closest( _settings.stepActionsSelector );

			// Get next visible step
			var nextStepElement = getNextVisibleStep( stepElement );

			// Maybe hide the proceed button if there is no next visible step
			if ( ! nextStepElement ) {
				// Maybe hide the step actions container
				if ( stepActions ) {
					stepActions.style.display = 'none';
				}

				// Skip to the next step
				continue;
			}

			// Update button label with next visible step's proceed label
			var proceedLabel = nextStepElement.getAttribute( _settings.stepProceedLabelAttribute );
			if ( proceedLabel ) {
				nextStepButton.textContent = proceedLabel;
			}

			// Ensure the button container is visible
			if ( stepActions ) {
				stepActions.style.display = '';
			}
		}

		// Maybe handle case where the current step has become hidden
		var currentStepElement = document.querySelector( _settings.currentStepSelector );
		if ( currentStepElement && 'no' === currentStepElement.getAttribute( _settings.stepVisibleAttribute ) ) {
			// Try to move to the next visible step, or fall back to the previous visible step
			var targetStep = getNextVisibleStep( currentStepElement ) || getPreviousVisibleStep( currentStepElement );
			if ( targetStep ) {
				currentStepElement.removeAttribute( _settings.stepCurrentAttribute );
				targetStep.setAttribute( _settings.stepCurrentAttribute, '' );
			}
		}

		// Update progress bar to reflect changes
		updateProgressBar();

		// Update class for steps before the current step
		updateStepBeforeCurrentClass();
	}



	/**
	 * Update the body classes for step states.
	 */
	var updateStepBodyClasses = function() {
		// Bail if not using multistep layout
		if ( 'yes' !== _settings.maybeDisablePlaceOrderButton || 'yes' !== _settings.isMultistepLayout ) { return; }

		// Remove current step class
		var allSteps = getAllSteps();
		for ( var i = 0; i < allSteps.length; i++ ) {
			var step = allSteps[i];
			var stepId = step.getAttribute( _settings.stepIdAttribute );
			var className = _settings.currentStepClassTemplate.replace( '##STEP_ID##', stepId );
			document.body.classList.remove( className );
		}

		// Remove last step class
		document.body.classList.remove( _settings.currentLastStepClass );

		// Maybe add current step class
		var currentStepElement = document.querySelector( _settings.currentStepSelector );
		var lastStepElement = document.querySelector( _settings.lastStepSelector );
		if ( currentStepElement ) {
			var stepId = currentStepElement.getAttribute( _settings.stepIdAttribute );

			// Add current step class
			var className = _settings.currentStepClassTemplate.replace( '##STEP_ID##', stepId );
			document.body.classList.add( className );

			// Maybe add last step class
			if ( lastStepElement ) {
				var currentStepId = currentStepElement.getAttribute( _settings.stepIdAttribute );
				var lastStepId = lastStepElement.getAttribute( _settings.stepIdAttribute );
				if ( lastStepId === currentStepId ) {
					document.body.classList.add( _settings.currentLastStepClass );
				}
			}
		}
	}

	/**
	 * Maybe disable the place order buttons.
	 */
	var maybeDisablePlaceOrderButton = function() {
		// Bail if not using multistep layout
		if ( 'yes' !== _settings.maybeDisablePlaceOrderButton || 'yes' !== _settings.isMultistepLayout ) { return; }

		// Check if current step is same as last step
		var currentStepElement = document.querySelector( _settings.currentStepSelector );
		var lastStepElement = document.querySelector( _settings.lastStepSelector );
		if ( currentStepElement && lastStepElement ) {
			var currentStepId = currentStepElement.getAttribute( _settings.stepIdAttribute );
			var lastStepId = lastStepElement.getAttribute( _settings.stepIdAttribute );
			var isDisabled = currentStepId !== lastStepId;

			var placeOrderButtons = document.querySelectorAll( _settings.placeOrderButtonSelector );
			for ( var i = 0; i < placeOrderButtons.length; i++ ) {
				var button = placeOrderButtons[i];
				button.disabled = isDisabled;
			}
		}
	}



	/**
	 * Update the global state of steps.
	 *
	 * @param   Event  _event  An unused `jQuery.Event` object.
	 * @param   Array  data   The updated checkout data.
	 */
	var updateGlobalStepStates = function( _event, data ) {
		updateStepBodyClasses();
		maybeDisablePlaceOrderButton();
	}


	/**
	 * Maybe change visibility status of checkout substep sections.
	 *
	 * @param   Event  _event  An unused `jQuery.Event` object.
	 * @param   Array  data   The updated checkout data.
	 */
	var maybeChangeSubstepState = function( _event, data ) {
		var substepElements = document.querySelectorAll( _settings.substepSelector );
		for ( var i = 0; i < substepElements.length; i++ ) {
			var substepElement = substepElements[i];
			var isSetExpanded = false;

			// Handle editable state
			var editableHiddenField = substepElement.querySelector( _settings.substepEditableStateFieldSelector );
			if ( editableHiddenField ) {
				if ( 'no' === editableHiddenField.value ) {
					substepElement.setAttribute( _settings.substepEditableStateAttribute, editableHiddenField.value );
				}
				else {
					substepElement.removeAttribute( _settings.substepEditableStateAttribute );
				}

				// Remove editable state hidden field, to avoid it being used again
				editableHiddenField.parentNode.removeChild( editableHiddenField );
			}

			// Handle expanded state
			var expandedHiddenField = substepElement.querySelector( _settings.substepExpandedStateFieldSelector );
			if ( expandedHiddenField ) {
				// Maybe expand section when not already expanded
				isSetExpanded = 'yes' === expandedHiddenField.value;
				if ( isSetExpanded && ! substepElement.classList.contains( _settings.isEditingClass ) ) {
					expandSubstepEdit( substepElement, true, false );
				}

				// Remove expanded state hidden field, to avoid it being used again
				expandedHiddenField.parentNode.removeChild( expandedHiddenField );
			}

			// Handle visibility state
			var visibilityHiddenFields = substepElement.querySelectorAll( _settings.substepVisibleStateFieldSelector );
			if ( visibilityHiddenFields.length > 0 ) {
				// When multiple compat plugins output visibility fields, hide the substep if any of them require it
				var visibilityValue = 'yes';

				// Iterate visibility hidden fields
				for ( var j = 0; j < visibilityHiddenFields.length; j++ ) {
					// Hide substep if any visibility field requires it
					if ( 'no' === visibilityHiddenFields[ j ].value ) {
						visibilityValue = 'no';
						break;
					}
				}

				// Change visibility state
				substepElement.setAttribute( _settings.substepVisibleStateAttribute, visibilityValue );

				// Maybe collapse substep edit
				// when substep is already hidden, set as complete and set as expanded
				if ( 'no' === visibilityValue && ! isSetExpanded && isStepComplete( substepElement ) ) {
					collapseSubstepEdit( substepElement, true, false );
				}

				// Remove all visibility state hidden fields, to avoid stale fields being used again
				for ( var k = 0; k < visibilityHiddenFields.length; k++ ) {
					visibilityHiddenFields[ k ].parentNode.removeChild( visibilityHiddenFields[ k ] );
				}
			}
		}

		// Update first/last visible substep attributes for each step
		updateSubstepFirstLastAttributes();
	}

	/**
	 * Update first/last visible substep attributes within each checkout step.
	 */
	var updateSubstepFirstLastAttributes = function() {
		var allSteps = getAllSteps();

		// Iterate steps
		for ( var i = 0; i < allSteps.length; i++ ) {
			var stepElement = allSteps[ i ];
			var substeps = stepElement.querySelectorAll( _settings.substepSelector );
			var visibleSubsteps = [];

			// Iterate substeps to collect visible ones
			for ( var j = 0; j < substeps.length; j++ ) {
				// Skip if substep is not visible
				if ( 'no' === substeps[ j ].getAttribute( _settings.substepVisibleStateAttribute ) ) { continue; }

				visibleSubsteps.push( substeps[ j ] );
			}

			// Reset first/last attributes on all substeps
			for ( var k = 0; k < substeps.length; k++ ) {
				substeps[ k ].removeAttribute( _settings.substepFirstAttribute );
				substeps[ k ].removeAttribute( _settings.substepLastAttribute );
			}

			// Set first/last attributes on visible substeps only
			if ( visibleSubsteps.length > 0 ) {
				visibleSubsteps[ 0 ].setAttribute( _settings.substepFirstAttribute, '' );
				visibleSubsteps[ visibleSubsteps.length - 1 ].setAttribute( _settings.substepLastAttribute, '' );
			}
		}
	}



	/**
	 * Maybe move place order section based on screen size.
	 */
	var maybeMovePlaceOrderSection = function() {
		// Bail if should not move the place order section
		if ( document.body.matches( _settings.placeOrderSkipMoveSelector ) ) { return; }

		// Get viewport width
		var viewportWidth = window.innerWidth;

		// Get place order sections
		var placeOrderMain = document.querySelector( _settings.placeOrderSectionMainSelector );
		var placeOrderPlaceholderMain = document.querySelector( _settings.placeOrderPlaceholderMainSelector );
		var placeOrderPlaceholderSidebar = document.querySelector( _settings.placeOrderPlaceholderSidebarSelector );

		// Bail if elements are not found
		if ( ! placeOrderMain || ! placeOrderPlaceholderMain || ! placeOrderPlaceholderSidebar ) { return; }

		// Maybe move to sidebar section
		if ( viewportWidth < 1000 && placeOrderPlaceholderSidebar.parentNode !== placeOrderMain.parentNode ) {
			placeOrderPlaceholderSidebar.parentNode.insertBefore( placeOrderMain, placeOrderPlaceholderSidebar.nextSibling );
		}
		// Maybe move to steps section
		else if ( viewportWidth >= 1000 && placeOrderPlaceholderMain.parentNode !== placeOrderMain.parentNode ) {
			placeOrderPlaceholderMain.parentNode.insertBefore( placeOrderMain, placeOrderPlaceholderMain.nextSibling );
		}
	};



	/**
	 * Maybe move order summary table based on screen size.
	 */
	var maybeMoveOrderSummaryTable = function() {
		// Bail if should not move the order summary table
		if ( document.body.matches( _settings.orderSummaryTableSkipMoveSelector ) ) { return; }

		// Get viewport width
		var viewportWidth = window.innerWidth;

		// Get place order sections
		var orderSummaryTable = document.querySelector( _settings.orderSummaryTableSelector );
		var orderSummaryTablePlaceholderMain = document.querySelector( _settings.orderSummaryTablePlaceholderMainSelector );
		var orderSummaryTablePlaceholderExtra = document.querySelector( _settings.orderSummaryTablePlaceholderExtraSelector );

		// Bail if elements are not found
		if ( ! orderSummaryTable || ! orderSummaryTablePlaceholderMain || ! orderSummaryTablePlaceholderExtra ) { return; }

		// Maybe move to extra section
		if ( document.body.matches( _settings.orderSummaryForceMoveSelector ) || ( viewportWidth < 1000 && orderSummaryTablePlaceholderExtra.parentNode !== orderSummaryTable.parentNode ) ) {
			orderSummaryTablePlaceholderExtra.parentNode.insertBefore( orderSummaryTable, orderSummaryTablePlaceholderExtra.nextSibling );
		}
		// Maybe move to main section
		else if ( viewportWidth >= 1000 && orderSummaryTablePlaceholderMain.parentNode !== orderSummaryTable.parentNode ) {
			orderSummaryTablePlaceholderMain.parentNode.insertBefore( orderSummaryTable, orderSummaryTablePlaceholderMain.nextSibling );
		}
	};



	/**
	 * Handle document clicks and route to the appropriate function.
	 */
	var handleClick = function( e ) {
		// NEXT STEP
		if ( e.target.closest( _settings.nextStepButtonSelector ) ) {
			e.preventDefault();
			var step = e.target.closest( _settings.stepSelector );
			maybeProceedNextStep( step );
		}
		// EDIT SUBSTEP
		else if ( e.target.closest( _settings.substepEditButtonSelector ) ) {
			e.preventDefault();
			var substepElement = e.target.closest( _settings.substepSelector );
			expandSubstepEdit( substepElement );
		}
		// SAVE SUBSTEP
		else if ( e.target.closest( _settings.substepSaveButtonSelector ) ) {
			e.preventDefault();
			var substepElement = e.target.closest( _settings.substepSelector );
			maybeSaveSubstep( substepElement );
		}
	};



	/**
	 * Handle keypress event.
	 */
	var handleKeyDown = function( e ) {
		// Should do nothing if the default action has been cancelled
		if ( e.defaultPrevented ) { return; }

		// ENTER or SPACE on handler elements
		if ( ( FCUtils.keyboardKeys.ENTER === e.key || FCUtils.keyboardKeys.SPACE === e.key ) && ( e.target.closest( _settings.substepEditButtonSelector ) || e.target.closest( _settings.substepSaveButtonSelector ) ) ) {
			// Simulate click
			handleClick( e );
		}
		// ENTER on form fields.
		// Prevents submit of the checkout form when pressing ENTER on a field inside the checkout form.
		else if ( FCUtils.keyboardKeys.ENTER === e.key && e.target.closest( _settings.checkoutFormSelector ) && e.target.closest( _settings.fieldSubmitFormSelector ) ) {
			e.preventDefault();

			// Maybe validate field
			if ( window.CheckoutValidation ) {
				var field = e.target.closest( _settings.fieldSubmitFormSelector );
				CheckoutValidation.validateField( field, 'step-validation' );
			}
		}
	};



	/**
	 * Initialize component and set related handlers.
	 */
	_publicMethods.init = function( options ) {
		// Bail if already initialized
		if ( _hasInitialized ) { return; }

		// Merge settings
		_settings = FCUtils.extendObject( _settings, options );

		// Add event listeners
		window.addEventListener( 'click', handleClick, true );
		document.addEventListener( 'keydown', handleKeyDown, true );

		// Add jQuery event listeners
		if ( _hasJQuery ) {
			$( document.body ).on( 'updated_checkout', maybeChangeSubstepState );
			$( document.body ).on( 'updated_checkout', maybeChangeStepVisibility );
			$( document.body ).on( 'updated_checkout', updateGlobalStepStates );
			$( document.body ).on( 'updated_checkout', maybeRemoveFragmentsLoadingClass );
		}

		// Maybe initialize resize observers
		if ( window.ResizeObserver ) {
			// Maybe enable place order move
			if ( 'yes' === _settings.enablePlaceOrderMove ) {
				// Run and initialize observer
				maybeMovePlaceOrderSection();
				_resizeObservers.push( new ResizeObserver( FCUtils.debounce( maybeMovePlaceOrderSection, _settings.placeOrderRefreshRate ) ) );
			}

			// Maybe enable order summary table move
			if ( 'yes' === _settings.enableOrderSummaryTableMove ) {
				// Run and initialize observer
				maybeMoveOrderSummaryTable();
				_resizeObservers.push( new ResizeObserver( FCUtils.debounce( maybeMoveOrderSummaryTable, _settings.orderSummaryTableRefreshRate ) ) );
			}

			// Add resize observers to document body
			for ( var i = 0; i < _resizeObservers.length; i++ ) {
				_resizeObservers[ i ].observe( document.body );
			}
		}

		// Finish initialization
		maybeChangeSubstepState();
		maybeChangeStepVisibility();
		updateGlobalStepStates();

		// Add init class
		document.body.classList.add( _settings.bodyClass );

		_hasInitialized = true;
	};



	//
	// Public APIs
	//
	return _publicMethods;

});
