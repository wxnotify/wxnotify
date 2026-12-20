{{--
    Opening and closing the two panels on the Live map (map-warnings holds their markup). It is
    window.wxLiveMapPanels, which the page's initLiveWeatherMap starts first. One panel is open at a time;
    its button or Escape closes it. A closed panel never hides a problem: each button shows a mark while
    a notice inside its panel is showing.
--}}
<script>
    if (! window.wxLiveMapPanels) {
        window.wxLiveMapPanels = (function () {
            const PANELS = ['warnings', 'layers'];
            const PROBLEMS = {
                warnings: ['[data-warnings-notice]', '[data-warnings-truncated]'],
                layers: ['[data-layers-notice]'],
            };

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

            return { init: init, destroy: destroy };
        })();
    }
</script>
