#!/usr/bin/env bash
# One-time setup of the GitHub repository, after the first push. Safe to run again.
set -euo pipefail
cd "$(dirname "$0")/.."
repo=${1:-ShimmyTheDev/freesletter}

gh repo edit "$repo" --enable-issues --enable-discussions --enable-wiki=false --delete-branch-on-merge --enable-squash-merge --enable-merge-commit=false \
	--add-topic wordpress-plugin --add-topic woocommerce --add-topic newsletter --add-topic email-marketing
node -e 'for (const l of require("./.github/labels.json")) console.log([l.name, l.color, l.description].join("\t"))' |
	while IFS=$'\t' read -r name color description; do
		gh label create "$name" --repo "$repo" --force --color "$color" --description "$description" </dev/null
	done
# Private reports of security problems, and alerts about vulnerable dependencies.
gh api -X PUT "repos/$repo/private-vulnerability-reporting" --silent
gh api -X PUT "repos/$repo/vulnerability-alerts" --silent
# Workflows may only read unless they ask for more, and those of outside contributors wait for approval.
gh api -X PUT "repos/$repo/actions/permissions/workflow" -f default_workflow_permissions=read -F can_approve_pull_request_reviews=false --silent
gh api -X PUT "repos/$repo/actions/permissions/fork-pr-contributor-approval" -f approval_policy=all_external_contributors --silent
# main: changes by pull request with passing tests; no force push, no deletion. The owner may bypass in an emergency.
gh api "repos/$repo/rulesets" --jq '.[] | select(.name == "main" or .name == "releases") | .id' | while read -r id; do gh api -X DELETE "repos/$repo/rulesets/$id" --silent; done
gh api -X POST "repos/$repo/rulesets" --silent --input - <<'J'
{
  "name": "main", "target": "branch", "enforcement": "active",
  "bypass_actors": [{ "actor_id": 5, "actor_type": "RepositoryRole", "bypass_mode": "always" }],
  "conditions": { "ref_name": { "include": ["~DEFAULT_BRANCH"], "exclude": [] } },
  "rules": [
    { "type": "deletion" }, { "type": "non_fast_forward" },
    { "type": "pull_request", "parameters": { "required_approving_review_count": 0, "dismiss_stale_reviews_on_push": false, "require_code_owner_review": false, "require_last_push_approval": false, "required_review_thread_resolution": false } },
    { "type": "required_status_checks", "parameters": { "strict_required_status_checks_policy": false, "required_status_checks": [{ "context": "Tests passed" }] } }
  ]
}
J
# Version tags publish releases, so only the owner may create, move or delete them.
gh api -X POST "repos/$repo/rulesets" --silent --input - <<'J'
{
  "name": "releases", "target": "tag", "enforcement": "active",
  "bypass_actors": [{ "actor_id": 5, "actor_type": "RepositoryRole", "bypass_mode": "always" }],
  "conditions": { "ref_name": { "include": ["refs/tags/v*"], "exclude": [] } },
  "rules": [{ "type": "creation" }, { "type": "update" }, { "type": "deletion" }]
}
J
echo "Done. For Claude's checks, add a key with a spending limit:  gh secret set ANTHROPIC_API_KEY --repo $repo"
