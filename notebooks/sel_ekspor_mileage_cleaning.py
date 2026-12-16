
peta = (
    df[['mileage', 'mileage_numeric']]
    .dropna()
    .drop_duplicates()
    .sort_values('mileage_numeric')
)
print(peta.to_string(index=False))

peta.to_json('mileage_map.json', orient='records', force_ascii=False, indent=2)

from google.colab import files
files.download('mileage_map.json')
