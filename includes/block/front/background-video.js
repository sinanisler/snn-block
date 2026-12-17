/**
 * Background videos (features/background-video.php): each file loads when its block comes near the screen, plays while it is
 * on screen and pauses outside it. With "reduce motion" on, or on a phone when the block says so, only the poster shows.
 */
( function () {
	'use strict';
	const still = window.matchMedia( '(prefers-reduced-motion: reduce)' );
	const allowed = ( v ) => ! still.matches && ! ( v.dataset.max && window.matchMedia( '(max-width:' + v.dataset.max + 'px)' ).matches );
	const near = new WeakSet();
	const update = ( v ) => {
		if ( ! near.has( v ) || ! allowed( v ) ) {
			v.pause();
			return;
		}
		if ( ! v.src ) {
			v.muted = true;
			v.src = v.dataset.src;
		}
		const p = v.play();
		if ( p && p.catch ) {
			p.catch( () => {} ); // The browser refused (data saver): the poster stays.
		}
	};
	const start = () => {
		const all = Array.from( document.querySelectorAll( 'video.snn-bg-video' ) );
		const io = new IntersectionObserver( ( list ) => list.forEach( ( e ) => {
			near[ e.isIntersecting ? 'add' : 'delete' ]( e.target );
			update( e.target );
		} ), { rootMargin: '200px' } );
		all.forEach( ( v ) => io.observe( v ) );
		const again = () => all.forEach( update );
		still.addEventListener( 'change', again );
		window.addEventListener( 'resize', again );
	};
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
