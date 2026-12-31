#!/usr/bin/env bash
# Send a released version to WordPress.org's plugin directory (Subversion).
# Run by .github/workflows/wordpress-org.yml from a checkout of the version's tag.
#   VERSION       for example 0.28.1
#   MODE          "check" (change nothing) or "publish"
#   SVN_PASSWORD  the WordPress.org SVN password, from the repository's secrets (publish only)
#   BUILD_ONLY    set to 1 to stop once the files are built (for trying it on a Mac)
set -euo pipefail

SLUG=journeyline
SVN_USER=cosmicm
SVN_URL="https://plugins.svn.wordpress.org/$SLUG"
SRC="$(cd "$(dirname "$0")/.." && pwd)"
WORK="${WORK:-$(mktemp -d)}"
BUILD="$WORK/build/$SLUG"

fail() { echo "STOPPED: $1" >&2; exit 1; }

[[ "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || fail "The version must look like 0.28.1."

# The plugin's files: no tests or git files (.gitattributes), and no GitHub updater, because
# WordPress.org updates plugins itself. The same steps as tools/build-releases.sh.
mkdir -p "$WORK/build"
git -C "$SRC" archive --format=tar --prefix="$SLUG/" HEAD | tar -x -C "$WORK/build"
rm -f "$BUILD/includes/ingotkit-updater.php"
grep -v '^ \* Update URI:' "$BUILD/$SLUG.php" > "$WORK/main.php"
cat "$WORK/main.php" > "$BUILD/$SLUG.php"

if grep -q "Update URI" "$BUILD/$SLUG.php"; then fail "The GitHub updater's line is still there."; fi
if [ -e "$BUILD/.github" ] || [ -e "$BUILD/tests" ] || [ -e "$BUILD/wporg-assets" ]; then fail "Development files got in."; fi
grep -Eq "^ \* Version: +${VERSION//./\\.}$" "$BUILD/$SLUG.php" || fail "$SLUG.php isn't version $VERSION."
grep -qx "Stable tag: $VERSION" "$BUILD/readme.txt" || fail "The readme's Stable tag isn't $VERSION."
grep -qx "= $VERSION =" "$BUILD/readme.txt" || fail "The readme has no changelog for $VERSION."
echo "Built $SLUG $VERSION: $(find "$BUILD" -type f | wc -l | tr -d ' ') files."
if [ "${BUILD_ONLY:-}" = "1" ]; then exit 0; fi

svn checkout --quiet --depth immediates "$SVN_URL" "$WORK/svn"
cd "$WORK/svn"
svn update --quiet --set-depth infinity trunk assets
svn update --quiet --set-depth immediates tags
if [ -e "tags/$VERSION" ]; then fail "Version $VERSION is already on WordPress.org."; fi

rsync -rc --delete "$BUILD/" trunk/
rsync -rc --delete --exclude README.md "$SRC/wporg-assets/" assets/

svn add --quiet --force trunk assets
svn status | sed -n 's/^! *//p' | while IFS= read -r gone; do svn rm --quiet "$gone@"; done
# So browsers show the pictures instead of downloading them.
find assets -name '*.png' -exec svn propset --quiet svn:mime-type image/png {} +
find assets -name '*.svg' -exec svn propset --quiet svn:mime-type image/svg+xml {} +
svn copy --quiet trunk "tags/$VERSION"

echo "What changes on WordPress.org:"
svn status

if [ "$MODE" != "publish" ]; then
	echo "CHECK ONLY: nothing was sent. Everything is ready to publish."
	exit 0
fi
[ -n "${SVN_PASSWORD:-}" ] || fail "The SVN_PASSWORD secret is missing in this repository's settings."
printf '%s' "$SVN_PASSWORD" | svn commit --non-interactive --no-auth-cache --username "$SVN_USER" --password-from-stdin -m "Release $VERSION"
echo "PUBLISHED: Journeyline $VERSION is on WordPress.org."
