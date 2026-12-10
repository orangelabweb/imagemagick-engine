'use strict';

/*
 * Runs js/ime-admin.js in a bare VM with stubbed browser globals, so the tests
 * need no dependencies: node --test "tests/js/*.test.js"
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const test = require( 'node:test' );
const vm = require( 'node:vm' );

const source = fs.readFileSync( path.join( __dirname, '../../js/ime-admin.js' ), 'utf8' );

const strings = {
	ime_nonce: 'nonce-value',
	ajaxurl: '/wp-admin/admin-ajax.php',
	request_failed: 'Request failed',
	path_found: 'Found',
	initial_tab: 'settings',
	enabled: true,
	mode: 'cli',
	regen_eta_fmt: 'about %d min',
	regen_failed_fmt: '%d failed',
	regen_done_fmt: '%d done',
	regen_paused: 'Paused',
	regen_running: 'Running',
	regen_ended: 'Ended',
	regen_ended_progress_fmt: '%1$s of %2$s',
};

function load( elements = {} ) {
	const listeners = {};
	const components = {};
	const requests = [];
	const pending = [];

	const fetch = ( url, options ) => new Promise( ( resolve, reject ) => {
		const params = new URLSearchParams( options.body );
		const request = { url, options, params, action: params.get( 'action' ), resolve, reject };
		requests.push( request );
		pending.push( request );
	} );

	const context = {
		URL,
		URLSearchParams,
		ime_admin: strings,
		Alpine: { data: ( name, factory ) => { components[ name ] = factory; } },
		document: {
			addEventListener: ( name, listener ) => { listeners[ name ] = listener; },
			getElementById: ( id ) => elements[ id ],
			querySelectorAll: () => [],
		},
		window: {
			fetch,
			location: { href: 'https://example.org/wp-admin/options-general.php?page=ime' },
			history: { replaceState: () => {} },
		},
	};

	vm.createContext( context );
	vm.runInContext( source, context );
	listeners[ 'alpine:init' ]();

	return {
		components,
		requests,
		// Answers the oldest unanswered request and lets its handlers run.
		async reply( body, ok = true ) {
			const request = pending.shift();
			request.resolve( { ok, json: async () => body } );
			await settle();
			return request;
		},
		async fail() {
			const request = pending.shift();
			request.reject( new Error( 'Network down' ) );
			await settle();
			return request;
		},
		pendingCount: () => pending.length,
	};
}

async function settle() {
	for ( let i = 0; i < 5; i++ ) {
		await new Promise( setImmediate );
	}
}

const success = ( data ) => ( { success: true, data } );
const failure = ( data ) => ( { success: false, data } );

async function startedRun( total = 10 ) {
	const page = load();
	const regen = page.components.imeRegen();

	regen.start();
	await page.reply( success( { total, done: 0, batch: 5 } ) );

	return { page, regen };
}

test( 'requests post the action and nonce', async () => {
	const page = load();

	page.components.imeRegen().loadState();

	const { url, options, params } = page.requests[ 0 ];
	assert.equal( url, strings.ajaxurl );
	assert.equal( options.method, 'POST' );
	assert.equal( params.get( 'action' ), 'ime_regen_state' );
	assert.equal( params.get( 'ime_nonce' ), 'nonce-value' );
} );

test( 'a run sends batches until the server says it finished', async () => {
	const { page, regen } = await startedRun();

	assert.equal( page.requests[ 1 ].action, 'ime_regen_batch' );

	await page.reply( success( { done: 5, total: 10, failed: [], failed_count: 0, finished: false } ) );
	assert.equal( regen.done, 5 );
	assert.equal( regen.percent, 50 );
	assert.equal( page.pendingCount(), 1 );

	await page.reply( success( { done: 10, total: 10, failed: [], failed_count: 0, finished: true } ) );
	assert.equal( regen.state, 'done' );
	assert.equal( page.pendingCount(), 0 );
} );

test( 'start sends the force flag', async () => {
	const page = load();
	const regen = page.components.imeRegen();

	regen.force = true;
	regen.start();

	assert.equal( page.requests[ 0 ].params.get( 'force' ), '1' );
} );

test( 'a server error on start is shown and no run begins', async () => {
	const page = load();
	const regen = page.components.imeRegen();

	regen.start();
	await page.reply( failure( { message: 'Select at least one image size.' } ) );

	assert.equal( regen.errorMessage, 'Select at least one image size.' );
	assert.equal( regen.state, 'idle' );
	assert.equal( regen.starting, false );
} );

test( 'a second start wins over a slower first one', async () => {
	const page = load();
	const regen = page.components.imeRegen();

	regen.start();
	regen.start();
	await page.reply( success( { total: 99 } ) );
	assert.equal( regen.state, 'idle' );

	await page.reply( success( { total: 7 } ) );
	assert.equal( regen.total, 7 );
	assert.equal( regen.state, 'running' );
} );

test( 'a transport failure pauses the run so it can be resumed', async () => {
	const { page, regen } = await startedRun();

	await page.fail();
	assert.equal( regen.state, 'running' );
	assert.equal( regen.paused, true );
	assert.equal( regen.errorMessage, 'Network down' );
	assert.equal( page.pendingCount(), 0 );

	regen.resume();
	assert.equal( regen.paused, false );
	assert.equal( regen.errorMessage, '' );
	assert.equal( page.requests.at( -1 ).action, 'ime_regen_batch' );
} );

test( 'an HTTP error pauses the run with the generic message', async () => {
	const { page, regen } = await startedRun();

	await page.reply( {}, false );

	assert.equal( regen.paused, true );
	assert.equal( regen.errorMessage, 'Request failed' );
} );

test( 'a vanished queue ends the run without an error and keeps the progress', async () => {
	const { page, regen } = await startedRun();

	await page.reply( success( { done: 5, total: 10, failed: [], failed_count: 0, finished: false } ) );
	await page.reply( failure( { message: 'No regeneration is in progress.', code: 'no_queue' } ) );

	assert.equal( regen.state, 'idle' );
	assert.equal( regen.ended, true );
	assert.equal( regen.errorMessage, '' );
	assert.equal( regen.endedProgressText, '5 of 10' );
} );

test( 'a batch answering after cancel is ignored', async () => {
	const { page, regen } = await startedRun();

	regen.cancel();
	await page.reply( success( { done: 5, total: 10, failed: [], failed_count: 0, finished: false } ) );

	assert.equal( regen.done, 0 );
	assert.equal( page.requests.filter( ( request ) => request.action === 'ime_regen_batch' ).length, 1 );

	await page.reply( success( { cancelled: true } ) );
	assert.equal( regen.state, 'idle' );
	assert.equal( regen.total, 0 );
} );

test( 'a batch the server reports as cancelled resets the page', async () => {
	const { page, regen } = await startedRun();

	await page.reply( success( { done: 5, total: 10, failed: [], failed_count: 0, finished: true, cancelled: true } ) );

	assert.equal( regen.state, 'idle' );
	assert.equal( regen.done, 0 );
} );

test( 'an unfinished run is restored as paused after a page load', async () => {
	const page = load();
	const regen = page.components.imeRegen();

	regen.loadState();
	await page.reply( success( { running: true, done: 3, total: 9, failed: [], failed_count: 2 } ) );

	assert.equal( regen.state, 'running' );
	assert.equal( regen.paused, true );
	assert.equal( regen.done, 3 );
	assert.equal( regen.failedCount, 2 );
	assert.equal( page.pendingCount(), 0 );
} );

test( 'the estimate stays hidden until there is enough data', () => {
	const regen = load().components.imeRegen();

	regen.total = 100;
	regen.done = 9;
	regen.batchTimes = [ { seconds: 10, images: 5 }, { seconds: 10, images: 4 } ];
	assert.equal( regen.etaText, '' );

	regen.done = 10;
	regen.batchTimes = [ { seconds: 10, images: 10 } ];
	assert.equal( regen.etaText, '' );
} );

test( 'the estimate averages only the last five batches', () => {
	const regen = load().components.imeRegen();

	regen.total = 130;
	regen.done = 10;
	regen.batchTimes = [
		{ seconds: 1000, images: 1 },
		{ seconds: 1, images: 1 },
		{ seconds: 1, images: 1 },
		{ seconds: 1, images: 1 },
		{ seconds: 1, images: 1 },
		{ seconds: 1, images: 1 },
	];

	assert.equal( regen.etaText, 'about 2 min' );
} );

test( 'progress never passes 100 percent', () => {
	const regen = load().components.imeRegen();

	assert.equal( regen.percent, 0 );

	regen.total = 10;
	regen.done = 12;
	assert.equal( regen.percent, 100 );
} );

test( 'a working path shows the engine and version', async () => {
	const page = load( { cli_path: { value: '/usr/bin' } } );
	const settings = page.components.imeSettings();

	settings.testCliPath();
	assert.equal( settings.cliPathTesting, true );
	assert.equal( page.requests[ 0 ].params.get( 'cli_path' ), '/usr/bin' );

	await page.reply( success( { found: true, engine: 'ImageMagick', version: '7.1' } ) );
	assert.equal( settings.cliPathOk, true );
	assert.equal( settings.cliPathMessage, 'ImageMagick 7.1' );
} );

test( 'a broken path shows the reason from the server', async () => {
	const page = load( { gm_path: { value: '/nope' } } );
	const settings = page.components.imeSettings();

	settings.testGmPath();
	assert.equal( page.requests[ 0 ].params.get( 'mode' ), 'graphicsmagick' );

	await page.reply( failure( { found: false, message: 'Directory does not exist.' } ) );
	assert.equal( settings.gmPathError, true );
	assert.equal( settings.gmPathMessage, 'Directory does not exist.' );
} );

test( 'the media button sends its attachment and ignores double clicks', async () => {
	const page = load();
	const media = page.components.imeMediaRegen();

	media.$root = { dataset: { postId: '12', sizes: 'thumbnail|medium', force: '1' } };
	media.regenerate();
	media.regenerate();

	assert.equal( page.requests.length, 1 );
	assert.equal( page.requests[ 0 ].params.get( 'id' ), '12' );
	assert.equal( page.requests[ 0 ].params.get( 'sizes' ), 'thumbnail|medium' );

	await page.reply( success( { message: 'Resized' } ) );
	assert.equal( media.busy, false );
	assert.equal( media.message, 'Resized' );
} );
