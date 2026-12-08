/**
 * Cross-document view transition: .index thumbnail <-> photo stage.
 *
 * The detail page's .stage always carries `view-transition-name: photo` (showcase.css).
 * Names must be unique per page, so on listings only the thumbnail involved in the
 * navigation gets the name, and only for the duration of the transition.
 *
 * Must be loaded in <head> as a classic script: `pagereveal` fires before the first
 * render, i.e. before deferred/module scripts run.
 */
( function ()
{
    var NAME = 'photo';

    function thumbFor( url )
    {
        if ( !url ) return null;
        var path = new URL( url, location.href ).pathname.replace( /\/$/, '' );
        var links = document.querySelectorAll( '.polaroid a.link' );
        for ( var i = 0; i < links.length; i++ )
        {
            if ( new URL( links[i].href ).pathname.replace( /\/$/, '' ) === path )
            {
                var item = links[i].closest( '.item' );
                return item ? item.querySelector( '.image' ) : null;
            }
        }
        return null;
    }

    function nameFor( el, transition )
    {
        if ( !el ) return;
        el.style.viewTransitionName = NAME;
        transition.finished.finally( function ()
        {
            el.style.viewTransitionName = '';
        });
    }

    // Listing -> detail: name the thumbnail being left.
    window.addEventListener( 'pageswap', function ( e )
    {
        if ( !e.viewTransition ) return;
        var url = e.activation && e.activation.entry ? e.activation.entry.url : lastClicked;
        nameFor( thumbFor( url ), e.viewTransition );
    });

    // Fallback for browsers without the Navigation API (no `e.activation`): remember the clicked link.
    var lastClicked = null;
    document.addEventListener( 'click', function ( e )
    {
        var link = e.target.closest && e.target.closest( '.polaroid a.link' );
        lastClicked = link ? link.href : null;
    }, true );

    // Detail -> listing (back/forward): name the thumbnail being returned to.
    window.addEventListener( 'pagereveal', function ( e )
    {
        if ( !e.viewTransition || !window.navigation || !navigation.activation || !navigation.activation.from ) return;
        nameFor( thumbFor( navigation.activation.from.url ), e.viewTransition );
    });
})();
