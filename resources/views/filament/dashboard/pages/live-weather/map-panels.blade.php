{{--
    Opening and closing the three panels on the Live map (map-warnings holds their markup). It is
    window.wxLiveMapPanels, which the page's initLiveWeatherMap starts first. One panel is open at a time;
    its button or Escape closes it. A closed panel never hides a problem: each button shows a mark while
    a notice inside its panel is showing.

    insets() says how much of each edge of the map is covered, measured as it is now. Every popup is panned
    clear of that, and map-warnings uses it when it flies to a warning.
--}}
<script>
    if (! window.wxLiveMapPanels) {
        window.wxLiveMapPanels = (function () {
            const PANELS = ['locations', 'warnings', 'layers'];
            const PROBLEMS = {
                locations: [],
                warnings: ['[data-warnings-notice]', '[data-warnings-truncated]'],
                layers: ['[data-layers-notice]'],
            };

            // The buttons along the top, the radar stack along the bottom (its height changes with the
            // legend, the banner and the phone settings row) and, on a wide screen, an open panel.
            function insets(page, map) {
                const area = map.getContainer().getBoundingClientRect();
                const controls = page.querySelector('[data-radar-controls]');
                const open = page.querySelector('[data-locations-body]:not([hidden]), [data-warnings-body]:not([hidden]), [data-layers-body]:not([hidden])');
                const covered = controls ? area.bottom - controls.getBoundingClientRect().top + 8 : 12;
                // A short map keeps some room between the two.
                const bottom = Math.max(12, Math.min(covered, area.height - 160));
                const wide = !! (window.matchMedia && window.matchMedia('(min-width: 1024px)').matches);
                const right = open && wide ? open.getBoundingClientRect().width + 24 : 12;

                return { topLeft: [56, 64], bottomRight: [right, bottom] };
            }

            function init(context) {
                const page = context.page;
                const cleanups = context.state.panelCleanups = [];
                const panels = PANELS.map((name) => ({
                    toggle: page.querySelector('[data-' + name + '-toggle]'),
                    body: page.querySelector('[data-' + name + '-body]'),
                    alert: page.querySelector('[data-' + name + '-alert]'),
                    problems: PROBLEMS[name].map((selector) => page.querySelector(selector)).filter(Boolean),
                })).filter((panel) => panel.toggle && panel.body);

                function listen(target, type, handler) {
                    target.addEventListener(type, handler);
                    cleanups.push(() => target.removeEventListener(type, handler));
                }

                function setOpen(panel, open) {
                    panel.body.hidden = ! open;
                    panel.toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                }

                const map = context.state.map;

                if (map) {
                    const clearOfControls = (event) => {
                        const covered = insets(page, map);

                        event.popup.options.autoPanPaddingTopLeft = covered.topLeft;
                        event.popup.options.autoPanPaddingBottomRight = covered.bottomRight;
                        event.popup.update();
                    };

                    map.on('popupopen', clearOfControls);
                    cleanups.push(() => map.off('popupopen', clearOfControls));
                }

                panels.forEach((panel) => {
                    listen(panel.toggle, 'click', () => {
                        const open = panel.body.hidden;

                        panels.forEach((other) => setOpen(other, false));
                        setOpen(panel, open);
                    });

                    if (! panel.alert || ! window.MutationObserver) { return; }

                    const mark = () => { panel.alert.hidden = panel.problems.every((problem) => problem.hidden); };
                    const observer = new MutationObserver(mark);

                    panel.problems.forEach((problem) => observer.observe(problem, { attributes: true, attributeFilter: ['hidden'] }));
                    cleanups.push(() => observer.disconnect());
                    mark();
                });

                // Below the lg breakpoint the radar's settings are tucked behind their own button.
                const settingsToggle = page.querySelector('[data-radar-settings-toggle]');
                const settings = page.querySelector('[data-radar-settings]');

                if (settingsToggle && settings) {
                    listen(settingsToggle, 'click', () => {
                        const open = settings.classList.contains('hidden');

                        settings.classList.toggle('hidden', ! open);
                        settings.classList.toggle('flex', open);
                        settingsToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                    });
                }

                listen(document, 'keydown', (event) => {
                    if (event.key !== 'Escape') { return; }

                    panels.filter((panel) => ! panel.body.hidden).forEach((panel) => {
                        setOpen(panel, false);
                        panel.toggle.focus();
                    });
                });
            }

            function destroy(state) {
                (state.panelCleanups || []).forEach((cleanup) => cleanup());
                state.panelCleanups = [];
            }

            return { init: init, destroy: destroy, insets: insets };
        })();
    }
</script>
