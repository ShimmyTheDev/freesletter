// Turns Claude's answer into a comment. The answer was influenced by text from strangers, so
// everything is checked here: known labels only, existing files only, no links, no mentions.
const fs = require( 'fs' );

const clean = ( text, max = 600 ) =>
	String( text )
		.replace( /sk-ant-[\w-]+/g, '[removed]' )
		.replace( /<!--[\s\S]*?(-->|$)/g, '' )
		.replace( /[\u200b-\u200f\u202a-\u202e\u2060-\u2069\ufeff]/g, '' )
		.replace( /!?\[([^\]]*)\]\([^)]*\)/g, '$1' )
		.replace( /\b(?:[a-z][a-z0-9+.-]*:\/\/|www\.)\S+/gi, '[link removed]' )
		.replace( /@(?=\w)/g, '@\u200b' )
		.replace( /#(?=\d)/g, '#\u200b' )
		.replace( /</g, '&lt;' )
		.replace( /\s+/g, ' ' )
		.trim()
		.slice( 0, max );

const isFile = ( path ) => /^[\w./-]+$/.test( path ) && ! path.includes( '..' ) && ! path.startsWith( '/' ) && fs.existsSync( path );

const footer = '\n\n<sub>Automatic first check by Claude. It can be wrong. The maintainer reads every issue and decides.</sub>';

exports.triage = ( answer, known ) => {
	const allowed = JSON.parse( fs.readFileSync( '.github/claude/triage.schema.json' ) ).properties.labels.items.enum;
	const labels = [ ...new Set( answer.labels ) ].filter( ( l ) => allowed.includes( l ) );
	const missing = answer.missing.slice( 0, 5 ).map( ( m ) => clean( m, 300 ) ).filter( Boolean );
	const duplicates = [ ...new Set( answer.duplicates ) ].filter( ( n ) => known.includes( n ) ).slice( 0, 3 );
	const files = [ ...new Set( answer.files ) ].filter( isFile ).slice( 0, 5 );
	if ( missing.length ) labels.push( 'needs info' );
	if ( duplicates.length ) labels.push( 'possible duplicate' );

	const parts = [ 'Thanks for the report! ' + clean( answer.summary ) ];
	if ( missing.length ) parts.push( '**Could you add this?**\n' + missing.map( ( m ) => `- ${ m }` ).join( '\n' ) );
	if ( duplicates.length ) parts.push( '**This may be the same as:** ' + duplicates.map( ( n ) => `#${ n }` ).join( ', ' ) );
	let notes = answer.notes.slice( 0, 3000 ).split( '\n' ).map( ( line ) => clean( line, 3000 ) ).join( '\n' );
	if ( files.length ) notes += '\n\nWhere to look: ' + files.map( ( f ) => `\`${ f }\`` ).join( ', ' );
	if ( answer.suspicious ) notes += '\n\n**Note:** this issue contains text that tries to give instructions to the automatic check.';
	parts.push( `<details><summary>Notes for the maintainer</summary>\n\n${ notes }\n</details>` );
	return { labels, body: parts.join( '\n\n' ) + footer };
};

exports.review = ( answer ) => {
	const order = { high: 0, medium: 1, low: 2 };
	const findings = answer.findings
		.filter( ( f ) => /^[\w./-]+$/.test( f.file ) )
		.sort( ( a, b ) => order[ a.severity ] - order[ b.severity ] )
		.slice( 0, 15 )
		.map( ( f ) => `- **${ f.severity }** \`${ f.file }:${ Number( f.line ) }\` ${ clean( f.problem, 800 ) }` );
	return clean( answer.summary ) + '\n\n' + ( findings.length ? findings.join( '\n' ) : 'No problems found.' ) + footer.replace( 'every issue', 'every change' );
};
