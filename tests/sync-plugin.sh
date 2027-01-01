#!/bin/sh
# Copies the plugin into the test site. A copy, never a link: WordPress's update backups
# and their cleanup follow links, which once deleted the repository's plugin folder.
set -e
REPO=$(cd "$(dirname "$0")/.." && pwd)
DEST="$REPO/tests/.wordpress/site/wp-content/plugins/boxing-canada-portal"
[ -L "$DEST" ] && rm "$DEST"

rm -rf "$DEST" && cp -R "$REPO/plugin/boxing-canada-portal" "$DEST"

# Boxing Canada Learning, a plugin of its own
rm -rf "$REPO/tests/.wordpress/site/wp-content/plugins/boxing-canada-learning"
cp -R "$REPO/learning/boxing-canada-learning" "$REPO/tests/.wordpress/site/wp-content/plugins/boxing-canada-learning"

# Boxing Canada Feedback, a plugin of its own
rm -rf "$REPO/tests/.wordpress/site/wp-content/plugins/boxing-canada-feedback"
cp -R "$REPO/feedback/boxing-canada-feedback" "$REPO/tests/.wordpress/site/wp-content/plugins/boxing-canada-feedback"

# Boxing Canada Hall of Fame, a plugin of its own
rm -rf "$REPO/tests/.wordpress/site/wp-content/plugins/boxing-canada-hall-of-fame"
cp -R "$REPO/hall-of-fame/boxing-canada-hall-of-fame" "$REPO/tests/.wordpress/site/wp-content/plugins/boxing-canada-hall-of-fame"

# Boxing Canada Athlete Review, a plugin of its own
rm -rf "$REPO/tests/.wordpress/site/wp-content/plugins/boxing-canada-athlete-review"
cp -R "$REPO/athlete-review/boxing-canada-athlete-review" "$REPO/tests/.wordpress/site/wp-content/plugins/boxing-canada-athlete-review"
