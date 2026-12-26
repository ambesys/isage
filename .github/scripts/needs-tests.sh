#!/usr/bin/env bash
# Prints "true" when the code must be tested and "false" when only documents
# changed since the last tested version. Any doubt or error means "true".
#
# Pull request: compares with the branch it merges into.
# main: compares with the last commit that passed CI on main, not just the
# previous one. A document change can therefore never hide a failure.
# Nightly: the same, with the last commit that passed PHP 8.5.
set -uo pipefail

case "${GITHUB_EVENT_NAME:-}" in
  pull_request)
    base=$(git rev-parse --verify --quiet 'HEAD^1') ;; # GitHub checks out a merge commit
  push | schedule)
    # Runs started by hand test both PHP versions. A merge tests only 8.4 and a nightly run only 8.5.
    base=$(gh api "repos/$GITHUB_REPOSITORY/actions/workflows/ci.yml/runs?branch=main&status=success&per_page=50" \
      --jq "[.workflow_runs[] | select(.event == \"$GITHUB_EVENT_NAME\" or .event == \"workflow_dispatch\")][0].head_sha // empty") ;;
  *)
    echo true; exit 0 ;;
esac

if [ -z "${base:-}" ] || ! git merge-base --is-ancestor "$base" HEAD 2>/dev/null; then echo true; exit 0; fi
# --no-renames: moving code into docs/ counts as a code change.
changed=$(git diff --name-only --no-renames "$base" HEAD) || { echo true; exit 0; }

if [ -n "$changed" ] && printf '%s\n' "$changed" | grep -qvE '^docs/|\.md$'; then echo true; else echo false; fi
