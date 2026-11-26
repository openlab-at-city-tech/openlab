<div class="modal-dialog" id="modalDialogUploadCSV">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal"
                aria-label="Close<?php esc_html_e('Close', 'openlab-gradebook')?>"><span
                    aria-hidden="true">&times;</span></button>

            <h4 class="modal-title" id="myModalLabel"><?php esc_html_e('Upload CSV', 'openlab-gradebook')?></h4>

        </div>
        <div class="modal-body">
            <div class="file-input">
                <input id="upload-csv-input" type="file" name="upload-csv" accept=".csv,text/csv">
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-default"
                data-dismiss="modal"><?php esc_html_e('Close', 'openlab-gradebook')?></button>
            <button id="uploadExternal" tabindex="500" title="Upload selected files"
                class="btn btn-primary fileinput-upload fileinput-upload-button"><i
                    class="dashicons dashicons-upload" aria-hidden="true"></i> <span class="hidden-xs">Upload</span></button>
        </div>
    </div>
</div>