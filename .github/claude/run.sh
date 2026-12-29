#!/usr/bin/env bash
# Run Claude on a prompt and print its checked answer as one line of JSON.
# Claude can only read files in this folder: no commands, no web, no writing, no GitHub access.
# Usage: run.sh triage|review <model> <budget in dollars>
set -euo pipefail
cd "$(dirname "$0")/../.."
claude --print --restricted --strict-mcp-config --no-session-persistence --disable-slash-commands \
	--tools "Read,Grep,Glob" --allowedTools "Read,Grep,Glob" \
	--model "$2" --max-budget-usd "$3" --output-format json \
	--json-schema "$(cat ".github/claude/$1.schema.json")" < ".github/claude/$1.md" |
	node -e '
		const out = JSON.parse( require( "fs" ).readFileSync( 0, "utf8" ) );
		const answer = ( Array.isArray( out ) ? out.at( -1 ) : out ).structured_output;
		if ( ! answer ) throw new Error( "Claude gave no answer" );
		console.log( JSON.stringify( answer ) );
	'
