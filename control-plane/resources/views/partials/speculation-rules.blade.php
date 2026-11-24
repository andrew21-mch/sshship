{{--
    Hover-prefetch for near-instant navigation (Chromium browsers; others ignore this).
    Only plain page views: anything with side effects or heavy/streaming responses is excluded.
    Add data-no-prefetch to a link to opt it out.
--}}
<script type="speculationrules">
{
  "prefetch": [{
    "source": "document",
    "where": { "and": [
      { "href_matches": "/*" },
      { "not": { "href_matches": [
        "/logout", "/locale/*", "/monitoring/telegram/*", "/observatory/*", "/billing/quick/*",
        "/billing/payments/*", "/auth/*", "/sso*", "/email/*", "/reset-password/*", "/teams/invite/*",
        "/status/*", "/exports/*", "/audit/export", "/api/*", "/admin/*",
        "/*stream*", "/*download*", "/*.csv", "/*.txt", "/*/terminal", "/*/terminal/*"
      ] } },
      { "not": { "selector_matches": "[data-no-prefetch], [download], [target=_blank]" } }
    ] },
    "eagerness": "moderate"
  }]
}
</script>
