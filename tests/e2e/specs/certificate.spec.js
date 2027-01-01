'use strict';

const { test, expect } = require( '@playwright/test' );
const { spawnSync } = require( 'child_process' );
const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );
const { fixtures, storagePath, withCoursePatch, adminApi, mintRest } = require( '../lib/helpers' );

const DEFAULT_CERT = {
	mode: 'design',
	design: 'classic',
	logo_id: 0,
	signature_id: 0,
	accent: '#5FE6AE',
	title: 'Certificate of Completion',
	line: 'has successfully completed',
	signed_by: '',
	role: '',
	paper: 'a4',
	orientation: 'landscape',
	custom_html: '',
};

function pdfText( buffer ) {
	const file = path.join( os.tmpdir(), 'mint-e2e-cert-' + Date.now() + '-' + Math.random().toString( 16 ).slice( 2 ) + '.pdf' );
	fs.writeFileSync( file, buffer );
	const result = spawnSync( 'pdftotext', [ file, '-' ], { encoding: 'utf8' } );
	fs.unlinkSync( file );
	if ( result.status !== 0 ) {
		throw new Error( result.stderr || 'pdftotext failed' );
	}
	return result.stdout;
}

const PNG = Buffer.from(
	'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
	'base64'
);

test.describe( 'Certificate designer', () => {
	test( 'admin designs a certificate and a finished student downloads a stable PDF', async ( { browser } ) => {
		const data = fixtures();
		const api = await adminApi();
		await mintRest( api, 'POST', '/certificate/settings', DEFAULT_CERT );
		const admin = await browser.newContext( { storageState: storagePath( 'e2e-admin' ) } );
		const page = await admin.newPage();

		await page.goto( '/wp-admin/admin.php?page=mint-lms-settings' );
		await expect( page.getByRole( 'heading', { name: '1. Choose a design' } ) ).toBeVisible();

		for ( const design of [ 'Classic', 'Modern', 'Minimal', 'Bold' ] ) {
			await page.getByRole( 'button', { name: design } ).click();
			await expect( page.getByRole( 'button', { name: design } ) ).toHaveAttribute( 'aria-pressed', 'true' );
			const frame = page.frameLocator( 'iframe[title="Certificate preview"]' );
			await expect( frame.locator( '.mint-cert--' + design.toLowerCase() ) ).toBeVisible();
		}

		await page.getByRole( 'button', { name: 'Classic' } ).click();
		await page.getByRole( 'button', { name: 'Upload logo' } ).click();
		const modal = page.locator( '.media-modal' );
		await expect( modal ).toBeVisible();
		const uploadTab = modal.getByRole( 'tab', { name: 'Upload files' } );
		if ( await uploadTab.count() ) {
			await uploadTab.click();
		}
		await modal.locator( 'input[type="file"]' ).setInputFiles( {
			name: 'e2e-cert-logo.png',
			mimeType: 'image/png',
			buffer: PNG,
		} );
		await expect( modal.locator( '.attachment.selected, .attachment.details' ).first() ).toBeVisible( { timeout: 30000 } );
		await modal.getByRole( 'button', { name: 'Use this image' } ).click();
		await expect( page.locator( '.mint-cert-media__preview img' ).first() ).toBeVisible();

		await page.getByRole( 'button', { name: 'Gold' } ).click();
		await page.getByLabel( 'Title' ).fill( 'E2E Certificate Title' );
		const preview = page.frameLocator( 'iframe[title="Certificate preview"]' );
		await expect( preview.getByText( 'E2E Certificate Title' ) ).toBeVisible();

		await page.getByRole( 'button', { name: 'Save certificate' } ).click();
		await expect( page.getByText( 'Certificate saved.' ) ).toBeVisible();
		await admin.close();

		await withCoursePatch( { certificate: true }, async () => {
			const done = await browser.newContext( { storageState: storagePath( 'e2e-student-done' ) } );
			const donePage = await done.newPage();
			const join = data.playerUrl.includes( '?' ) ? '&' : '?';
			await donePage.goto( data.playerUrl + join + 'mint_course=' + data.courseId + '&mint_complete=1' );
			const link = donePage.getByRole( 'link', { name: 'Download certificate (PDF)' } );
			await expect( link ).toBeVisible();
			const href = await link.getAttribute( 'href' );
			const first = await donePage.request.get( href );
			expect( first.ok() ).toBeTruthy();
			expect( first.headers()[ 'content-type' ] ).toContain( 'application/pdf' );
			const firstBody = await first.body();
			expect( firstBody.subarray( 0, 4 ).toString() ).toBe( '%PDF' );
			const firstText = pdfText( firstBody );
			expect( firstText ).toContain( 'E2E Certificate Title' );

			const editor = await browser.newContext( { storageState: storagePath( 'e2e-admin' ) } );
			const editorPage = await editor.newPage();
			await editorPage.goto( '/wp-admin/admin.php?page=mint-lms-settings' );
			await editorPage.getByLabel( 'Title' ).fill( 'Changed after issue' );
			await editorPage.getByRole( 'button', { name: 'Save certificate' } ).click();
			await expect( editorPage.getByText( 'Certificate saved.' ) ).toBeVisible();
			await editor.close();

			const second = await donePage.request.get( href );
			const secondBody = await second.body();
			expect( secondBody.subarray( 0, 4 ).toString() ).toBe( '%PDF' );
			const secondText = pdfText( secondBody );
			expect( secondText ).toContain( 'E2E Certificate Title' );
			expect( secondText ).not.toContain( 'Changed after issue' );
			expect( secondText ).toBe( firstText );
			await done.close();
		} );

		await mintRest( api, 'POST', '/certificate/settings', DEFAULT_CERT );
	} );
} );
