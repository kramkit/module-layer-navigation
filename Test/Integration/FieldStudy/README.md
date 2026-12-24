# Offline field study

Export daily aggregate session counts locally, without customer identifiers. Use one row per date, store and group. Every store-day must have both groups. `control` and `scenario` can represent randomized groups observed on the same day. For before/after, pair comparable days using an agreed analysis date and retain the actual period mapping outside this tool. Seasonality and other changes limit interpretation. Metrics count sessions in which the event occurred, not total events. Sessions must be positive and metric counts cannot exceed sessions. Columns and order are strict.

Synthetic example (`example.csv`):

```csv
date,store,group,sessions,filter_uses,empty_results,add_to_cart_sessions
2026-01-01,main,control,100,30,8,12
2026-01-01,main,scenario,100,35,6,14
```

Run `python3 field_study.py example.csv` and `python3 -m unittest discover -s . -p 'test_*.py'`. Each metric uses all exposed sessions as its denominator. Count only empty results after a filter interaction. The number of sessions with empty results cannot exceed the number using filters. The module’s selection counters alone cannot supply session conversion metrics. Use a separate, consented aggregate export.

The script compares pooled rates and averages the differences across matched store-days with equal weight. It flags changes in direction between the two measures. At seven or more pairs it also reports the standard error of the mean daily difference assuming independence. Repeated customers, correlated dates and campaign changes can make that assumption unreliable. Inspect each store separately before drawing conclusions. The report never assigns a winner.
