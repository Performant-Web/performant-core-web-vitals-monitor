import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, outboundLogger, outboundRequests } from './utils/debug-log';
import { readFileSync } from 'fs';

const SLUG = 'performant-core-web-vitals-monitor';
const SCREEN = `tools.php?page=${ SLUG }&tab=templates`;
const COLUMNS = 'key,template,url,visits,lcp_p75,lcp_rating,lcp_flag,inp_p75,inp_rating,inp_flag,cls_p75,cls_rating,cls_flag,ttfb_p75,ttfb_rating,ttfb_flag,fcp_p75,fcp_rating,fcp_flag';

test.describe( 'Download CSV', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( SLUG ).catch( () => {} );
		testsCli( `wp eval-file wp-content/plugins/${ SLUG }/tests/fixtures/vitals/load.php flag-worse` );
		outboundLogger( 'on' );
	} );

	test.afterEach( () => {
		outboundLogger( 'off' );
	} );

	test( 'the Templates tab sends the file and nothing leaves the site', async ( { admin, page } ) => {
		await admin.visitAdminPage( SCREEN );
		const download = page.waitForEvent( 'download' );
		await page.getByRole( 'link', { name: 'Download CSV' } ).click();
		const file = await download;
		expect( file.suggestedFilename() ).toMatch( /^core-web-vitals-template-28d-.*\.csv$/ );
		const text = readFileSync( ( await file.path() ) as string, 'utf8' );
		expect( text.split( '\n' )[ 0 ] ).toBe( COLUMNS );
		expect( outboundRequests() ).toEqual( [] );
	} );
} );
