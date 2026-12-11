/** global: Craft, Garnish */
(($) => {
	Craft.MultiDatePicker = Craft.MultiDatePicker || {};

	/**
	 * Manages one Multi Date Picker field: the chips row, the hidden JSON
	 * value input, and the "add date" HUD. Both the date and time inputs
	 * reuse Craft's own native widgets — jQuery UI datepicker and Craft's
	 * jquery.timepicker — rather than a third-party calendar/clock or the
	 * browser's native <input type="date/time">, so the HUD looks and
	 * behaves exactly like a real Craft date/time field (see
	 * _includes/forms/date.twig, time.twig, datetime.twig).
	 */
	Craft.MultiDatePicker.Input = Garnish.Base.extend({
		$container: null,
		$chips: null,
		$addBtn: null,
		$valueInput: null,
		entries: null,
		settings: null,
		hud: null,

		init: function (container, settings) {
			this.$container = $(container);
			this.settings = $.extend(
				{
					ranges: "allow",
					includeTime: false,
					minDate: null,
					maxDate: null,
					maxEntries: null,
				},
				settings,
			);

			this.$chips = this.$container.find(".md-chips");
			this.$addBtn = this.$container.find(".md-add-btn");
			this.$valueInput = this.$container.find(".md-value-input");

			try {
				this.entries = JSON.parse(this.$valueInput.val() || "[]");
			} catch (e) {
				this.entries = [];
			}

			this.addListener(this.$addBtn, "activate", "openAddForm");
			this.addListener(this.$chips, "click", "handleChipClick");

			this.updateAddBtnState();
		},

		handleChipClick: function (ev) {
			var $btn = $(ev.target).closest(".md-chip-remove");

			if (!$btn.length) {
				return;
			}

			var index = $btn.closest(".md-chip").data("index");
			this.entries.splice(index, 1);
			this.syncValue();
			this.renderChips();
			this.updateAddBtnState();
		},

		openAddForm: function () {
			// Garnish.HUD doesn't close/clean up a previously opened HUD on
			// its own when a new one is created from the same trigger, so
			// without this the old one's shade/footer markup piles up in
			// the DOM (and visually bleeds through) every time "Add date"
			// is clicked again.
			if (this.hud) {
				this.hud.destroy();
				this.hud = null;
			}

			var $body = $('<div class="md-add-form"/>');
			var $rangeToggle = null;
			var $end = null;
			var showToggle = this.settings.ranges === "allow";
			var alwaysRange = this.settings.ranges === "require";

			if (showToggle) {
				var rangeToggleId = "md-range-toggle-" + Math.random().toString(36).slice(2);
				$rangeToggle = $("<input/>", {type: "checkbox", class: "checkbox", id: rangeToggleId});
				var $rangeLabel = $("<label/>", {for: rangeToggleId}).text(
					Craft.t("multi-date-picker", "This is a date range"),
				);

				$body.append($('<div class="field checkboxfield"/>').append($rangeToggle).append($rangeLabel));
			}

			// Each date field needs much more horizontal room once it also
			// carries a time input (.datetimewrapper's date+time pair, not
			// just a single date input), so side-by-side-with-wrap only
			// makes sense in date-only mode — with time included, stack
			// Start/End in a full-width column instead.
			var $dateFields = $('<div class="md-date-fields"/>').toggleClass(
				"md-date-fields--with-time",
				this.settings.includeTime,
			);

			var $start = this.buildDateField(
				Craft.t("multi-date-picker", alwaysRange ? "Start date" : "Date"),
			);
			$dateFields.append($start.$field);

			if (showToggle || alwaysRange) {
				$end = this.buildDateField(Craft.t("multi-date-picker", "End date"));
				$dateFields.append($end.$field);

				if (showToggle) {
					$end.$field.addClass("hidden");

					$rangeToggle.on("change", () => {
						$end.$field.toggleClass("hidden", !$rangeToggle.is(":checked"));
						this.clearFieldError($end);
					});
				}
			}

			$body.append($dateFields);

			$body.append(
				$('<div class="hud-footer flex flex-center"/>')
					.append('<div class="flex-grow"></div>')
					.append($('<button type="submit" class="btn submit"/>').text(Craft.t("multi-date-picker", "Add"))),
			);

			var datepickerOptions = $.extend({}, Craft.datepickerOptions, {
				minDate: this.settings.minDate ? this.parseStoredDate(this.settings.minDate) : null,
				maxDate: this.settings.maxDate ? this.parseStoredDate(this.settings.maxDate) : null,
			});

			this.hud = new Garnish.HUD(this.$addBtn, $body, {
				onShow: () => {
					this.initDateField($start, datepickerOptions);

					if ($end) {
						this.initDateField($end, datepickerOptions);
					}
				},
				onSubmit: this.handleAdd.bind(this, $rangeToggle, $start, $end),
			});
		},

		// Builds a {$field, $inputWrapper, $dateInput, $timeInput} set
		// matching the exact markup _includes/forms/datetime.twig produces
		// (.datetimewrapper > .datewrapper + .timewrapper, each a plain text
		// input plus its data-icon glyph) — the widgets themselves are only
		// attached once the HUD is actually shown, in initDateField().
		// $inputWrapper (the `.input` div) is what gets the `errors` class
		// Craft's own CSS uses to draw a red border around an invalid field.
		buildDateField: function (label) {
			var $dateInput = $('<input type="text" class="text" placeholder=" " readonly/>');
			var $wrapper = $('<div class="datetimewrapper"/>').append(
				$('<div class="datewrapper"/>').append($dateInput).append('<div data-icon="date"></div>'),
			);

			var $timeInput = null;

			if (this.settings.includeTime) {
				$timeInput = $('<input type="text" class="text" placeholder=" "/>');
				$wrapper.append($('<div class="timewrapper"/>').append($timeInput).append('<div data-icon="time"></div>'));
			}

			var $inputWrapper = $('<div class="input"/>').append($wrapper);

			var $field = $('<div class="field"/>').append(
				$('<div class="heading"/>').append($("<label/>").text(label)),
				$inputWrapper,
			);

			return {$field: $field, $inputWrapper: $inputWrapper, $dateInput: $dateInput, $timeInput: $timeInput};
		},

		initDateField: function ($dateField, datepickerOptions) {
			$dateField.$dateInput.datepicker(
				$.extend({}, datepickerOptions, {
					onSelect: () => this.clearFieldError($dateField),
				}),
			);

			if ($dateField.$timeInput) {
				$dateField.$timeInput.timepicker($.extend({}, Craft.timepickerOptions));
				Craft.ui.remediateTimepickerA11y($dateField.$timeInput);
			}
		},

		// Shows Craft's standard field-error treatment (red input border +
		// a `ul.errors` message list) on a built date field.
		markFieldError: function ($dateField, message) {
			$dateField.$inputWrapper.addClass("errors");

			var $list = $dateField.$field.children("ul.errors");

			if (!$list.length) {
				$list = $('<ul class="errors"/>').appendTo($dateField.$field);
			}

			$list.empty().append($("<li/>").text(message));
		},

		clearFieldError: function ($dateField) {
			$dateField.$inputWrapper.removeClass("errors");
			$dateField.$field.children("ul.errors").remove();
		},

		handleAdd: function ($rangeToggle, $start, $end) {
			var isRange = this.settings.ranges === "require" || ($rangeToggle && $rangeToggle.is(":checked"));

			this.clearFieldError($start);

			if ($end) {
				this.clearFieldError($end);
			}

			var entry;

			if (isRange) {
				var start = this.readDateField($start);
				var end = this.readDateField($end);
				var hasError = false;

				if (!start) {
					this.markFieldError($start, Craft.t("multi-date-picker", "Date is required."));
					hasError = true;
				}

				if (!end) {
					this.markFieldError($end, Craft.t("multi-date-picker", "Date is required."));
					hasError = true;
				}

				// Both are zero-padded "Y-m-d" or "Y-m-d H:i" strings of
				// equal length, so a plain lexical comparison sorts them
				// chronologically — no need to parse back into Dates.
				if (!hasError && end < start) {
					this.markFieldError($end, Craft.t("multi-date-picker", "“End” must be on or after “Start”."));
					hasError = true;
				}

				if (hasError) {
					return;
				}

				entry = {type: "range", start: start, end: end};
			} else {
				var date = this.readDateField($start);

				if (!date) {
					this.markFieldError($start, Craft.t("multi-date-picker", "Date is required."));
					return;
				}

				entry = {type: "single", date: date};
			}

			this.entries.push(entry);
			this.syncValue();
			this.renderChips();
			this.updateAddBtnState();

			if (this.hud) {
				this.hud.hide();
			}
		},

		// Reads a {$dateInput, $timeInput} pair back into the "Y-m-d" or
		// "Y-m-d H:i" wire format normalizeValue()/serializeValue() on the
		// PHP side expect.
		readDateField: function ($dateField) {
			var date = $dateField.$dateInput.datepicker("getDate");

			if (!date) {
				return null;
			}

			var iso = this.formatDateForStorage(date);

			if (!this.settings.includeTime) {
				return iso;
			}

			var timeDate = $dateField.$timeInput ? $dateField.$timeInput.timepicker("getTime") : null;
			var time = timeDate ? this.formatTimeForStorage(timeDate) : "00:00";

			return iso + " " + time;
		},

		formatDateForStorage: (date) => {
			var pad = (n) => (n < 10 ? "0" : "") + n;

			return date.getFullYear() + "-" + pad(date.getMonth() + 1) + "-" + pad(date.getDate());
		},

		formatTimeForStorage: (date) => {
			var pad = (n) => (n < 10 ? "0" : "") + n;

			return pad(date.getHours()) + ":" + pad(date.getMinutes());
		},

		// Parses a stored "Y-m-d" or "Y-m-d H:i" string as a local date (not
		// UTC), so display formatting can't shift it to the adjacent day.
		parseStoredDate: (stored) => {
			var dateAndTime = stored.split(" ");
			var dateParts = dateAndTime[0].split("-").map(Number);
			var date = new Date(dateParts[0], dateParts[1] - 1, dateParts[2]);

			if (dateAndTime[1]) {
				var timeParts = dateAndTime[1].split(":").map(Number);
				date.setHours(timeParts[0], timeParts[1] || 0, 0, 0);
			}

			return date;
		},

		formatForDisplay: function (date) {
			if (!this.settings.includeTime) {
				return Craft.formatDate(date);
			}

			// toLocaleTimeString() defaults to the *browser's* locale, which
			// can disagree with the CP's configured language (e.g. always
			// showing 12-hour "AM/PM" in a Dutch CP) — use the CP's own
			// locale instead, same as <html lang> reflects.
			var cpLocale = document.documentElement.lang || undefined;

			return Craft.formatDate(date) + " " + date.toLocaleTimeString(cpLocale, {hour: "2-digit", minute: "2-digit"});
		},

		updateAddBtnState: function () {
			var atLimit = !!(this.settings.maxEntries && this.entries.length >= this.settings.maxEntries);
			this.$addBtn.toggleClass("disabled", atLimit).prop("disabled", atLimit);
		},

		renderChips: function () {
			this.$chips.empty();

			$.each(
				this.entries,
				function (index, entry) {
					var label =
						entry.type === "range"
							? this.formatForDisplay(this.parseStoredDate(entry.start)) +
								" – " +
								this.formatForDisplay(this.parseStoredDate(entry.end))
							: this.formatForDisplay(this.parseStoredDate(entry.date));

					var $chip = $('<div class="chip small removable md-chip"/>')
						.attr("data-index", index)
						.append(
							$('<div class="chip-content"/>').append(
								$('<div class="chip-label"/>').append($("<div/>").text(label)),
								$('<div class="chip-actions"/>').append(
									$('<button type="button" class="btn chromeless md-chip-remove"/>')
										.attr("data-icon", "remove")
										.attr("aria-label", Craft.t("multi-date-picker", "Remove")),
								),
							),
						);

					this.$chips.append($("<li/>").append($chip));
				}.bind(this),
			);
		},

		syncValue: function () {
			this.$valueInput.val(JSON.stringify(this.entries));
		},

		destroy: function () {
			if (this.hud) {
				this.hud.destroy();
			}

			this.base();
		},
	});
})(jQuery);
