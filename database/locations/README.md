# Global location data

These files come from [GeoNames](https://www.geonames.org) and are licensed
under [Creative Commons Attribution 4.0](https://creativecommons.org/licenses/by/4.0/).

| File | Contents |
| ---- | -------- |
| `countryInfo.txt` | Countries, ISO codes, phone codes and postal-code formats |
| `admin1CodesASCII.txt` | First-level regions (states, provinces, regions) |
| `admin2Codes.txt` | Second-level regions, used here for Philippine provinces |
| `cities1000.txt.gz` | Populated places with a population of at least 1,000 |

The import script reads the gzip file directly, so the PHP `zip` extension is
not required.

## Import

Run once after applying the schema or the location migration:

```bash
php database/import-locations.php --fresh
```

`--fresh` empties `cities`, `states` and `countries` first, then repopulates
them. Without `--fresh`, rows are upserted and removed entries are left in
place.

## Philippines handling

GeoNames stores Philippine cities under a region (`admin1`) and a province
(`admin2`). To keep the address hierarchy natural, the importer:

- imports the 83 provinces as states, stripping the `Province of ` prefix;
- maps the National Capital Region to one state named `National Capital Region`;
- maps NCR cities, which GeoNames assigns to Manila districts, to that state;
- skips records whose name starts with `Brgy.` or `Barangay` to keep the city
  list readable;
- skips the handful of cities with no resolvable province.

Other countries use their first-level regions. If a country has cities but no
first-level region data, the importer creates a single state named after the
country so the city list still works.

To refresh the data, download newer files from GeoNames with the same names,
re-create `cities1000.txt.gz`, and run the import again.
