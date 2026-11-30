# Decisions

Small choices made while building, so nobody has to guess later. Newest last.

- W2–W10 modules are not core: a restaurant needs a plan that includes them. `DemoSeeder` gives Baobab Table a "Demo (all modules)" plan; tests use `withAllModules()`.
- POS and KDS are full-width pages inside the restaurant panel, so they reuse its sign-in, tenancy and permissions. They do not load Filament's sidebar chrome on small screens.
- Live updates: events broadcast on private `tenant.{id}.branch.{id}.*` channels. Reverb is optional; without it POS and KDS poll every 5 seconds.
- Products are sold at every branch unless some are ticked; the per-branch price override in branch_menu_item is not edited yet.
- Sold out lasts until the main branch's business day ends.
- Zones are the existing dining areas, now linked to a floor. A drag-and-drop floor plan editor is left for later; tables already store x/y.
