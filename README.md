# SaferHTMLTag MediaWiki extension

 SaferHTMLTag is an extension that prevents unauthorized users from editing
 pages where the <html> tag is defined when raw html ($wgRawHtml) is enabled.


## Developing and installing

For information on installing SaferHTMLTag on a local wiki, please
see https://www.mediawiki.org/wiki/Extension:SaferHTMLTag

## Signed html tags

Detecting every way of producing an html tag when a page is saved is not
possible: parser functions can build the tag from anything, including the
current time (see issue #5). So the decision is also taken when the page is
displayed.

- When a user with the `edit-html` right saves a page, each literal
  `<html>` tag gets a `sig` attribute: an HMAC, keyed from `$wgSecretKey`,
  of the page title and the tag's content.
- At display time, an html tag only outputs its raw HTML when its signature
  matches. Otherwise an error is shown and the page is added to the tracking
  category "Pages with unvalidated raw HTML".

Consequences:

- Changing a tag's content, or copying it to another page, invalidates the
  signature until a user with `edit-html` saves the page again. This
  includes moving the page.
- An html tag in a template is checked against the template's own title, so
  templates keep working wherever they are used.
- Raw HTML built dynamically (`{{#tag:html|...}}` with expanded content) is
  never signed, so it is never displayed.
- Changing `$wgSecretKey` invalidates every signature.

Known limit: a signature is bound to the page and the content, not to a
revision. If raw HTML is removed from a page, the page can be edited again by
anyone, and someone could copy a signed tag from the page history and bring
it back in an obfuscated form that the save-time checks miss
(`{{#{{#if:1|tag:html|if:}}|...|sig=...}}`). Only HTML that an authorized
user once wrote for that very page can come back this way, but around
wikitext of the attacker's choosing. Binding the signature to a revision
would close this, but would break signatures on every revision saved without
a pre-save transform (protection, rollback, move).

`$wgSaferHTMLTagEnforceSignatures` (default `true`) can be set to `false`
during the transition: unsigned tags are still displayed, but their pages go
to the tracking category.

To sign existing pages (saved as `--user`, who needs `edit-html`; with
ApprovedRevs, pages with pending revisions are skipped and listed):

```sh
php maintenance/run.php ./extensions/SaferHTMLTag/maintenance/signHtmlTags.php --user=Name --dry-run
php maintenance/run.php ./extensions/SaferHTMLTag/maintenance/signHtmlTags.php --user=Name
```

## Bot passwords and OAuth

A bot password or OAuth session only holds the rights its grants cover.
The `edithtml` grant gives `edit-html`.
