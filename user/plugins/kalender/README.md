# Kalender — Grav-plugin

Eenvoudige kalender op basis van gewone Grav-pagina's. Geen database, geen
`.ics`, geen sync en geen aanpassingen aan je thema.

## Wat het doet

- Templates `kalender` en `event` worden door de plugin geleverd.
- Blueprints zorgen voor invoervelden in Admin (datum, tijd, locatie,
  korte beschrijving, herhaling).
- `kalender_events()` in Twig geeft de eerstvolgende activiteiten, inclusief
  uitgevouwen herhalingen.
- CSS wordt automatisch geladen (uit te zetten in de plugininstellingen).

## Twig

```twig
{% for row in kalender_events() %}
  {{ row.start|date('d-m-Y H:i') }} — {{ row.title }}
{% endfor %}
```

Of met eigen waarden:

```twig
{% set rows = kalender_events(5, 365) %}
```

`row` bevat: `start`, `end`, `title`, `url`, `location`, `summary`,
`recurring`, `page`.

## Herhaling

`repeat: weekly | biweekly | monthly`, optioneel met `repeat_until`.

- Wekelijks/tweewekelijks: dezelfde weekdag.
- Maandelijks: dezelfde dag van de maand; maanden zonder die dag worden
  overgeslagen.

## Configuratie

`user/config/plugins/kalender.yaml` of Admin → Plugins → Kalender:

```yaml
enabled: true
load_css: true
default_limit: 10
default_horizon_days: 180
```

Per kalenderpagina overschrijfbaar met `limit` en `horizon_days`.
