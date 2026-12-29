{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<div class="generic-page-wrapper">
	<h1>{{$title}}</h1>
	<p>{{$description}}</p>
	<p><a href="{{$url}}">{{$url}}</a></p>
	<form action="settings/profile/theme" method="post" autocomplete="off" enctype="multipart/form-data">
		<input type="hidden" name="form_security_token" value="{{$form_security_token}}">
		{{include file="field_select.tpl" field=$theme}}
		<div class="form-group field">
			<label for="id_themefile">{{$upload_label}}</label>
			<input type="file" name="themefile" id="id_themefile" accept=".html,.htm,.txt,text/html" aria-describedby="themefile_tip">
			<span class="help-block field_help" id="themefile_tip">{{$upload_help}}</span>
		</div>
		{{if $delete_own}}
			{{include file="field_checkbox.tpl" field=$delete_own}}
		{{/if}}
		<div class="settings-submit-wrapper">
			<button type="submit" class="btn btn-primary settings-submit">{{$submit}}</button>
		</div>
	</form>
	{{if $groups}}
	<h2>{{$options_title}}</h2>
	<p>{{$options_help}}</p>
	<form action="settings/profile/theme" method="post" autocomplete="off">
		<input type="hidden" name="form_security_token" value="{{$form_security_token}}">
		<input type="hidden" name="options_theme" value="{{$options_theme}}">
		<div class="panel-group panel-group-settings">
			{{foreach $groups as $group}}
			<details class="panel settings-section">
				<summary class="section-subtitle-wrapper panel-heading accordion-toggle settings-heading"><h2>{{$group.title}}</h2></summary>
				<div class="panel-body">
					{{if $group.options.0.type == 'image'}}
					<p>{{$image_help}}</p>
					{{/if}}
					{{foreach $group.options as $option}}
						{{if $option.type == 'if'}}
							{{include file="field_checkbox.tpl" field=$option.field}}
						{{elseif $option.type == 'select'}}
							{{include file="field_select.tpl" field=$option.field}}
						{{else}}
							{{* The name comes from the theme, the template for input fields of frio doesn't escape it *}}
							<div class="form-group field input">
								<label for="id_{{$option.field.0}}">{{$option.field.1}}</label>
								{{if $option.type == 'text'}}
								<textarea class="form-control" name="{{$option.field.0}}" id="id_{{$option.field.0}}" rows="1" dir="auto">{{$option.field.2}}</textarea>
								{{elseif $option.type == 'image'}}
								<div class="input-group">
									<input class="form-control" type="text" name="{{$option.field.0}}" id="id_{{$option.field.0}}" value="{{$option.field.2}}">
									<span class="input-group-btn">
										<button type="button" class="btn btn-default theme-image-select" data-field="{{$option.field.0}}" title="{{$photos_help}}">{{$photos}}</button>
									</span>
								</div>
								{{else}}
								<input class="form-control" type="{{$option.input}}" name="{{$option.field.0}}" id="id_{{$option.field.0}}" value="{{$option.field.2}}">
								{{/if}}
							</div>
						{{/if}}
					{{/foreach}}
				</div>
				<div class="panel-footer settings-submit-wrapper">
					<button type="submit" class="btn btn-primary settings-submit">{{$submit}}</button>
				</div>
			</details>
			{{/foreach}}
		</div>
		{{include file="field_checkbox.tpl" field=$reset}}
		<div class="settings-submit-wrapper">
			<button type="submit" class="btn btn-primary settings-submit">{{$submit}}</button>
		</div>
	</form>
	<script>
		$(function() {
			$('body')
				.off('click.profile-theme')
				.on('click.profile-theme', '.theme-image-select', function() {
					Dialog.doImageBrowser('profiletheme', this.dataset.field);
				})
				.off('fbrowser.photo.profiletheme')
				.on('fbrowser.photo.profiletheme', function(e, filename, embedcode, id, img) {
					// The browser returns a preview, the scale 0 is the original size
					$('#id_' + id).val(img.replace(/-\d+(\.\w+)?$/, '-0$1'));
					if ($.colorbox) {
						$.colorbox.close();
					}
				});
		});
	</script>
	{{/if}}
</div>
