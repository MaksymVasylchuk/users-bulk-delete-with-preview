<?php
// Print whether the Pro features run in this process (checked by run.sh before the Pro tests count).
echo 'Pro features: ', class_exists( '\UsersBulkDeleteWithPreviewPro\Licensing\UbdwppLicense' ) && \UsersBulkDeleteWithPreviewPro\Licensing\UbdwppLicense::can_use_pro() ? 'on' : 'OFF', "\n";
