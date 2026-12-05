#!/usr/bin/env bash
# Applies the rulesets in this folder to the GitHub repository, creating or
# updating each one by name. GitHub only allows rulesets on a private repository
# with a paid plan, so run this right after making the repository public:
#
#   .github/rulesets/apply.sh            # the repository of the current checkout, after you confirm it
#   .github/rulesets/apply.sh owner/repo
#
# Also turns on secret scanning, push protection and Dependabot alerts, which
# are free on public repositories. Needs gh, signed in as a repository admin.
set -euo pipefail
cd "$(dirname "$0")"
if [ $# -ge 1 ]; then
  repo="$1"
else
  # gh picks the base repository from its default-repo setting or the remotes,
  # which in a fork's clone may be the upstream, so confirm it first.
  repo=$(gh repo view --json nameWithOwner --jq .nameWithOwner)
  if [ -t 0 ]; then
    read -r -p "Apply the rulesets and security settings to $repo? [y/N] " answer
    case "$answer" in [yY]*) ;; *) echo "Nothing changed. Pass owner/repo to choose another repository."; exit 1 ;; esac
  else
    echo "Not a terminal: pass owner/repo to say which repository to change." >&2
    exit 1
  fi
fi
echo "Repository: $repo"

for file in *.json; do
  name=$(jq -r .name "$file")
  # Only the repository's own rulesets: an organisation ruleset of the same name
  # can't be updated through the repository.
  id=$(gh api --paginate "repos/$repo/rulesets?includes_parents=false" \
    --jq ".[] | select(.source_type == \"Repository\" and .name == \"$name\") | .id")
  if [ -n "$id" ]; then
    gh api -X PUT "repos/$repo/rulesets/$id" --input "$file" --silent && echo "Updated ruleset \"$name\""
  else
    gh api -X POST "repos/$repo/rulesets" --input "$file" --silent && echo "Created ruleset \"$name\""
  fi
done

gh api -X PATCH "repos/$repo" --silent --input - <<'JSON'
{ "security_and_analysis": {
    "secret_scanning": { "status": "enabled" },
    "secret_scanning_push_protection": { "status": "enabled" } } }
JSON
gh api -X PUT "repos/$repo/vulnerability-alerts" --silent
echo "Secret scanning, push protection and Dependabot alerts are on for $repo"
