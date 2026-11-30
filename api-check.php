<?php
// Retired legacy diagnostic endpoint. It previously exposed destructive
// operations and supplier configuration. Keep this path inert during rollout.
http_response_code(410);
header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store');
echo "This diagnostic endpoint has been retired.\n";
