#!/usr/bin/env bash
# Sends a campaign to 5,000 people on the test site while killing the sender again and again,
# then checks in the mail catcher that nobody received it twice.
set -euo pipefail
cd "$(dirname "$0")/../.."
D="docker compose --profile tools run --rm -T"
curl -s -X DELETE http://localhost:8091/api/v1/messages >/dev/null
$D cli wp eval '
wp_set_current_user( 1 );
Freesletter\Settings::save( array( "hourly_limit" => 0, "batch_size" => 500 ) );
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->prefix}freesletter_subscribers WHERE email LIKE \"load%\"" );
$values = array();
for ( $i = 1; $i <= 5000; $i++ ) { $values[] = $wpdb->prepare( "(%s, %s, \"confirmed\", %s, \"load\", UTC_TIMESTAMP())", "load$i@example.com", "Load$i", bin2hex( random_bytes( 20 ) ) ); }
$wpdb->query( "INSERT INTO {$wpdb->prefix}freesletter_subscribers (email, first_name, status, token, source, created_at) VALUES " . implode( ",", $values ) );
$id = Freesletter\Campaigns::save( 0, array( "subject" => "Load {first_name}", "name" => "Load test", "content" => "<p>Hi {first_name}, <a href=\"https://example.com/\">link</a></p>" ) );
Freesletter\Campaigns::start( $id );
update_option( "freesletter_load_test", $id );
' 2>/dev/null
kills=0
start=$(date +%s)
while :; do
	state=$($D cli wp eval 'echo Freesletter\Campaigns::find( (int) get_option( "freesletter_load_test" ) )->status;' 2>/dev/null)
	[ "$state" = sending ] || break
	# Two senders at once, both killed without warning after a few seconds.
	docker compose exec -T -u www-data wordpress bash -c '
		cd /var/www/html
		for n in 1 2; do timeout -s KILL $((2 + RANDOM % 5)) php -r "define(\"WP_USE_THEMES\",false); \$_SERVER[\"HTTP_HOST\"]=\"localhost:8090\"; require \"wp-load.php\"; while (true) { Freesletter\Queue::run(); usleep(50000); }" & done; wait' >/dev/null 2>&1 || true
	kills=$((kills + 2))
	# Do not wait five minutes for messages left open by the killed sender.
	$D cli wp db query "UPDATE wp_freesletter_queue SET claimed_at = '2020-01-01' WHERE status = 'sending'" >/dev/null 2>&1
done
echo "State: $state, senders killed: $kills, seconds: $(($(date +%s) - start))"
$D cli wp db query "SELECT status, COUNT(*) AS messages FROM wp_freesletter_queue WHERE campaign_id = (SELECT option_value FROM wp_options WHERE option_name = 'freesletter_load_test') GROUP BY status" 2>/dev/null
python3 - <<'P'
import json, urllib.request, collections
seen, start = collections.Counter(), 0
while True:
    page = json.load(urllib.request.urlopen(f"http://localhost:8091/api/v1/messages?limit=1000&start={start}"))["messages"]
    if not page: break
    seen.update(m["To"][0]["Address"] for m in page); start += len(page)
twice = [a for a, n in seen.items() if n > 1]
print(f"Received by {len(seen)} people, more than once: {len(twice)}")
raise SystemExit(1 if twice else 0)
P
