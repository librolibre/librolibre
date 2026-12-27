/** Open Library's medium covers are 180 px wide and look blurred when shown big: this asks for the large one. */
export function largeCover(url: string): string {
  return url.replace(/(covers\.openlibrary\.org\/.+)-M\.jpg$/, '$1-L.jpg');
}

/** The cover as it was uploaded to Open Library, sometimes much bigger than the large one. */
export function originalCover(url: string): string {
  return url.replace(/(covers\.openlibrary\.org\/.+)-[ML]\.jpg$/, '$1.jpg');
}
