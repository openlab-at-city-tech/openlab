define([
	"jquery",
	"backbone",
	"underscore",
	"models/User",
	"models/UserList"
], function($, Backbone, _, User, UserList) {
	var newGradebook = {};
	var error = "";
	var uploadModal = Backbone.View.extend({
		id: "upload-csv",
		className: "modal fade",
		events: {
			"shown.modal": "renderUploader",
			"hidden.modal": "editCancel",
			"click #uploadExternal": "uploadFile"
		},
		initialize: function(options) {
			this.course = options.course;
			this.gradebook = options.gradebook;
			return this;
		},
		render: function() {
			var self = this;
			var template = _.template($("#upload-csv").html());
			var compiled = template({});
			self.$el.html(compiled);
			this.$el.modal("show");
			return self.el;
		},
		renderUploader: function() {
			var self = this;

			this.$("#upload-csv-input").on("change", function() {
				error = "";
				self.$("#upload-csv-error-message").remove();
				self.$(".modal-content").toggleClass("upload-active", this.files.length > 0);
			});
		},
		showError: function(html) {
			error = html || '<p id="upload-csv-error-message" class="text-danger">CSV not successfully uploaded.</p>';
			this.$("#upload-csv-input").val("");
			this.$(".modal-content").removeClass("upload-active");
			this.$(".upload-csv-progress").remove();
			this.$(".file-input").after(error);
		},
		editCancel: function() {
			this.$el.data("modal", null);
			this.remove();
			Backbone.pubSub.trigger("closeUploadCSV", newGradebook);
			return false;
		},
		updateGradebook: function() {
			console.log("self.newGradebook in updateGradebook", newGradebook);
			Backbone.pubSub.trigger("newGradebookCSV", newGradebook);
		},
		uploadFile: function() {
			var self = this;
			var input = this.$("#upload-csv-input")[0];
			var data = new FormData();

			if (!input || !input.files.length) {
				return;
			}
			data.append("upload-csv", input.files[0]);
			this.$("#uploadExternal").prop("disabled", true);
			this.$(".file-input").append('<p class="upload-csv-progress">Adding to Gradebook...</p>');

			$.ajax({
				url: oplbGradebook.ajaxURL +
					"?action=oplb_gradebook_upload_csv&nonce=" +
					oplbGradebook.nonce +
					"&gbid=" +
					this.course.get("id"),
				type: "POST",
				data: data,
				processData: false,
				contentType: false,
				dataType: "json"
			})
				.done(function(response) {
					if (!response || response.error || !response.content) {
						self.showError(response && response.error);
						return;
					}
					self.$(".file-input").html(response.message);
					newGradebook = response.content;
					self.$(".modal-content").removeClass("upload-active").addClass("upload-successful");
					self.updateGradebook();
				})
				.fail(function() {
					self.showError();
				})
				.always(function() {
					self.$("#uploadExternal").prop("disabled", false);
				});
		}
	});

	return uploadModal;
});
