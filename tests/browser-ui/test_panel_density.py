"""Synthetic CSS smoke test using shipped Filament CSS (not a Laravel integration test).
Run with Python Playwright and installed Chromium; set CHROMIUM_PATH if necessary.
"""
from pathlib import Path
import os
from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[2]
NATIVE = (ROOT / 'public/css/filament/filament/app.css').read_text()
PANEL = (ROOT / 'public/css/personal-panel/panel.css').read_text()
WIDTHS = (320, 375, 390, 430, 640, 768, 1024, 1440, 1536, 1920, 2560, 3440, 3840)


def fixture(dark=False):
    fields = ''.join(f'''<div class="fi-grid-col"><div class="fi-sc-component">
      <div class="fi-fo-field"><div class="fi-fo-field-label-ctn"><label class="fi-fo-field-label-content">Поле {i} с длинным названием</label></div>
      <div class="fi-fo-field-content-col"><div class="fi-input-wrp"><input class="fi-input" value="test.example.test"></div></div></div>
      </div></div>''' for i in range(8))
    cells = ''.join(f'''<td class="fi-ta-cell"><div class="fi-ta-cell-label">Столбец {i}</div><div class="fi-ta-cell-content"><div class="fi-ta-text">Значение {i}</div></div></td>''' for i in range(12))
    return f'''<!doctype html><html lang="ru" class="{'dark' if dark else ''}"><head><meta name="viewport" content="width=device-width, initial-scale=1">
      <style>@media(min-width:1024px) {{ .fixture-shell {{display:grid;grid-template-columns:16rem minmax(0,1fr)}} }}
      @media(min-width:640px) {{ .fixture-table {{min-width:1100px}} }} </style></head>
      <body class="fi-body"><div class="fixture-shell"><aside></aside><main class="fi-main"><div class="fi-page"><div class="fi-page-header-main-ctn">
      <header class="fi-header"><h1 class="fi-header-heading">Редактирование сущности</h1></header><div class="fi-page-content">
      <form class="fi-sc-form"><section class="fi-section"><div class="fi-section-header"><div class="fi-section-header-content"><h2 class="fi-section-header-heading">Основные сведения</h2></div></div><div class="fi-section-content-ctn"><div class="fi-section-content">
      <div class="fi-sc fi-sc-has-gap fi-grid md:fi-grid-cols xl:fi-grid-cols 2xl:fi-grid-cols" style="--cols-default:repeat(1,minmax(0,1fr));--cols-md:repeat(2,minmax(0,1fr));--cols-xl:repeat(3,minmax(0,1fr));--cols-2xl:repeat(4,minmax(0,1fr))">{fields}</div>
      </div></div></section><div class="fi-form-actions"><button class="fi-btn" type="button">Сохранить</button></div></form>
      <div class="fi-ta-ctn"><div class="fi-ta-header">Группы</div><div class="fi-ta-content-ctn"><table class="fi-ta-table fi-ta-table-stacked-on-mobile fixture-table"><tbody><tr class="fi-ta-row">{cells}</tr></tbody></table></div></div>
      </div></div></div></main></div></body></html>'''


def main():
    with sync_playwright() as p:
        executable = os.getenv('CHROMIUM_PATH')
        options = {'executable_path': executable} if executable else {}
        browser = p.chromium.launch(**options, args=['--no-sandbox', '--disable-dev-shm-usage'])
        try:
            for dark in (False, True):
                for width in WIDTHS:
                    context = browser.new_context(viewport={'width': width, 'height': 850}, has_touch=width < 640, is_mobile=width < 640)
                    page = context.new_page()
                    page.set_content(fixture(dark))
                    page.add_style_tag(content=NATIVE)
                    page.add_style_tag(content=PANEL)
                    metrics = page.evaluate('''() => {
                      const el=s=>document.querySelector(s), css=s=>getComputedStyle(el(s));
                      return {doc:document.documentElement.scrollWidth, viewport:document.documentElement.clientWidth,
                        form:el('.fi-sc-form').getBoundingClientRect().width, max:parseFloat(css('.fi-sc-form').maxInlineSize),
                        input:el('.fi-input').getBoundingClientRect().height, button:el('.fi-btn').getBoundingClientRect().height,
                        section:parseFloat(css('.fi-section-content').paddingTop), gap:parseFloat(css('.fi-page-header-main-ctn').rowGap),
                        table:el('.fi-ta-content-ctn').scrollWidth, tableViewport:el('.fi-ta-content-ctn').clientWidth};
                    }''')
                    assert metrics['doc'] <= metrics['viewport'] + 1, (width, dark, metrics)
                    assert metrics['form'] <= metrics['max'] + 1 and metrics['max'] <= 1792, metrics
                    assert metrics['section'] <= 16 and metrics['gap'] <= 20, metrics
                    if width < 640:
                        assert metrics['input'] >= 44 and metrics['button'] >= 44, metrics
                    else:
                        assert metrics['input'] >= 30 and metrics['button'] >= 30, metrics
                    if 640 <= width <= 1024:
                        assert metrics['table'] > metrics['tableViewport'], metrics
                    context.close()
            print('Synthetic compact CSS smoke: 26 viewport/theme combinations OK')
        finally:
            browser.close()


if __name__ == '__main__':
    main()
