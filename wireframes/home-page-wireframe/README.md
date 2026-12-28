# IBN Technologies Homepage Wireframe

Standalone homepage proposal for review. This folder is separate from the existing Laravel website.

## Preview

From the project root, run:

```bash
php -S localhost:8088 -t wireframes/home-page-wireframe wireframes/home-page-wireframe/index.php
```

Then open http://localhost:8088/.

You can also open `index.html` directly in a browser. After changing the Blade templates or content, regenerate that static copy with:

```bash
php wireframes/home-page-wireframe/index.php --export
```

The preview requires only PHP and the files in this folder.

## Files

- `views/index.blade.php`: page layout and section order.
- `views/partials/`: header, footer, individual homepage sections, and reusable service card and contact form.
- `data/content.php`: shared services, clients, certifications, testimonials, and website links.
- `css/wireframe.css`: responsive styles scoped to `.ibn-wireframe`.
- `css/icons.css` and `fonts/`: local copies of the Font Awesome icons.
- `js/wireframe.js`: navigation, search, testimonials, interactive hero effects, and preview forms.
- `index.php`: standalone preview and static export.

Images and logos are represented by placeholders. Contact forms display a preview message and do not send data. Links to individual service and resource pages point to the public IBN Technologies website.

## Integration after approval

1. Copy the approved section templates into `resources/views/components/home/` or a new Blade directory, and update the `@include` paths.
2. Move the required data from `data/content.php` into the homepage controller or existing CMS sources.
3. Copy the styles and scripts into the Laravel asset directories and register them with Vite. Keep the `.ibn-wireframe` wrapper around integrated sections.
4. Replace placeholder logos and images with the approved website assets, and replace the preview contact forms with the existing Livewire contact form and contact modal.
5. Reuse the existing website header and footer, which this wireframe recreates.

Do not integrate this wireframe until the design has been reviewed and approved.
