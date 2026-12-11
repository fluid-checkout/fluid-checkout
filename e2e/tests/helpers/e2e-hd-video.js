/**
 * Record a page at 2× the CSS viewport (device pixels).
 * Playwright's built-in recorder caps VP8 at 1 Mbps and does not keep deviceScaleFactor in the file.
 */

const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );
const { spawn } = require( 'child_process' );

const VIEWPORT = { width: 1280, height: 720 };
const DEVICE_SCALE_FACTOR = 2;
const VIDEO_WIDTH = VIEWPORT.width * DEVICE_SCALE_FACTOR;
const VIDEO_HEIGHT = VIEWPORT.height * DEVICE_SCALE_FACTOR;

/**
 * @return {string}
 */
function resolveFfmpeg() {
	const root = process.env.PLAYWRIGHT_BROWSERS_PATH || path.join( process.env.HOME || '', 'Library/Caches/ms-playwright' );
	const dir = fs.readdirSync( root ).find( ( name ) => name.startsWith( 'ffmpeg-' ) );
	if ( ! dir ) {
		throw new Error( `ffmpeg not found under ${ root }` );
	}
	const binary = process.platform === 'darwin' ? 'ffmpeg-mac' : 'ffmpeg-linux';
	return path.join( root, dir, binary );
}

/**
 * @param {import('@playwright/test').Page} page
 */
async function startHdVideo( page ) {
	const client = await page.context().newCDPSession( page );
	const tempPath = path.join( os.tmpdir(), `fc-e2e-hd-${ process.pid }-${ Date.now() }.webm` );
	const ffmpeg = spawn( resolveFfmpeg(), [
		'-loglevel', 'error',
		'-f', 'image2pipe',
		'-framerate', '25',
		'-c:v', 'mjpeg',
		'-i', 'pipe:0',
		'-an',
		'-r', '25',
		'-vf', `scale=${ VIDEO_WIDTH }:${ VIDEO_HEIGHT }:force_original_aspect_ratio=decrease,pad=${ VIDEO_WIDTH }:${ VIDEO_HEIGHT }:(ow-iw)/2:(oh-ih)/2`,
		'-c:v', 'vp8',
		'-crf', '8',
		'-b:v', '8M',
		'-deadline', 'realtime',
		'-cpu-used', '4',
		'-y',
		tempPath,
	], { stdio: [ 'pipe', 'ignore', 'pipe' ] } );

	let ffmpegError = '';
	ffmpeg.stderr.on( 'data', ( chunk ) => {
		ffmpegError += chunk.toString();
	} );

	const screencastOptions = {
		format: 'jpeg',
		quality: 80,
		maxWidth: VIDEO_WIDTH,
		maxHeight: VIDEO_HEIGHT,
		everyNthFrame: 1,
	};

	let session = client;
	let writeChain = Promise.resolve();
	let lastBuffer = null;
	let lastAt = 0;
	const fps = 25;

	const writeBuffer = ( buffer ) => {
		writeChain = writeChain.then( () => new Promise( ( resolve ) => {
			if ( ! ffmpeg.stdin.writable ) {
				resolve();
				return;
			}
			if ( ffmpeg.stdin.write( buffer ) ) {
				resolve();
				return;
			}
			ffmpeg.stdin.once( 'drain', resolve );
		} ) ).catch( () => {} );
	};

	const pushFrame = ( buffer, now ) => {
		if ( lastBuffer ) {
			const repeat = Math.max( 1, Math.round( fps * ( now - lastAt ) / 1000 ) );
			for ( let index = 0; index < repeat; index++ ) {
				writeBuffer( lastBuffer );
			}
		}
		lastBuffer = buffer;
		lastAt = now;
	};

	const bind = ( cdp ) => {
		cdp.on( 'Page.screencastFrame', ( event ) => {
			cdp.send( 'Page.screencastFrameAck', { sessionId: event.sessionId } ).catch( () => {} );
			pushFrame( Buffer.from( event.data, 'base64' ), Date.now() );
		} );
	};

	const beginCast = async () => {
		try {
			await session.send( 'Page.startScreencast', screencastOptions );
		} catch ( error ) {
			session = await page.context().newCDPSession( page );
			bind( session );
			await session.send( 'Page.startScreencast', screencastOptions );
		}
	};

	bind( session );

	page.on( 'framenavigated', ( frame ) => {
		if ( frame !== page.mainFrame() ) {
			return;
		}
		beginCast().catch( () => {} );
	} );

	await beginCast();

	const finalizeEncode = async () => {
		await session.send( 'Page.stopScreencast' ).catch( () => {} );
		if ( lastBuffer ) {
			pushFrame( Buffer.alloc( 0 ), Date.now() );
		}
		await writeChain.catch( () => {} );
		if ( ffmpeg.stdin.writable ) {
			ffmpeg.stdin.end();
		}
		const exitCode = await new Promise( ( resolve ) => {
			if ( ffmpeg.exitCode !== null ) {
				resolve( ffmpeg.exitCode );
				return;
			}
			ffmpeg.on( 'close', resolve );
		} );
		if ( exitCode !== 0 || ! fs.existsSync( tempPath ) ) {
			if ( fs.existsSync( tempPath ) ) {
				fs.unlinkSync( tempPath );
			}
			throw new Error( `HD video encode failed (${ exitCode }): ${ ffmpegError.trim() }` );
		}
		return tempPath;
	};

	return {
		/**
		 * @param {string} outputPath
		 */
		async save( outputPath ) {
			const encodedPath = await finalizeEncode();
			fs.mkdirSync( path.dirname( outputPath ), { recursive: true } );
			fs.copyFileSync( encodedPath, outputPath );
			fs.unlinkSync( encodedPath );
		},
		async discard() {
			try {
				await finalizeEncode();
			} catch ( error ) {
				// Encoding may fail on a short run; still drop the temp file.
			}
			if ( fs.existsSync( tempPath ) ) {
				fs.unlinkSync( tempPath );
			}
		},
	};
}

/**
 * Keep custom HD webm (default: failed runs only). Set E2E_KEEP_VIDEO=1 to always keep.
 *
 * @param {{ runThrew?: boolean, hadBlockingLog?: boolean }} flags
 * @return {boolean}
 */
function shouldKeepHdVideo( flags = {} ) {
	if ( process.env.E2E_KEEP_VIDEO === '1' ) {
		return true;
	}
	return Boolean( flags.runThrew || flags.hadBlockingLog );
}

module.exports = {
	VIEWPORT,
	DEVICE_SCALE_FACTOR,
	VIDEO_WIDTH,
	VIDEO_HEIGHT,
	startHdVideo,
	shouldKeepHdVideo,
};