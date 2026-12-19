# Request: Ctrl+K palette should use the server search (dashboard module -> UI foundation)

The backend is ready: `GET /search?q=<text>` (permission `search.use`, 60 requests/minute/user, min 2 characters).

```
200 {"q":"ali","groups":[{"key":"students","label":{"en":"Students","ur":"طلبہ"},
      "items":[{"id":"<uuid>","title":"Ali Raza","subtitle":"MAIN-26-00012 · MAIN · Active","href":"/students/<uuid>"}]},
     {"key":"invoices"|"receipts"|"certificates", ...}]}
```

* Groups are present only when the user holds the matching permission (students.view, invoices.view, payments.view, certificates.view)
  and only contain rows of the user's current branch / accessible branches (max 8 per group).
* `resources/js/components/dashboard/GlobalSearchBox.tsx` exports `globalSearch(q, signal)` and the `SearchGroup` / `SearchItem`
  types; the dashboard already uses it in an inline search box.

Needed in `components/shell/CommandPalette.tsx` (shared file, not edited by the dashboard module): when `q.trim().length >= 2`,
debounce 250 ms, call `globalSearch(q, abortSignal)` and append one section per group (header = `pick(group.label)`, each item runs
`router.visit(item.href)`) below the matching nav commands; show a skeleton row while loading and ignore stale responses (AbortController).
Nothing else is required on the server.
