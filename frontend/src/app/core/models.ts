// Shapes of the API responses (see http://localhost:8000/docs/api).

/** The logged-in user's own profile (GET /me, POST /auth/token). */
export interface OwnUser {
  id: number;
  username: string;
  photo_url: string | null;
  description: string | null;
  languages: string[];
  average_rating: number | null;
  ratings_count: number;
  exchanges_count: number;
  member_since: string;
  email: string;
  location: { latitude: number; longitude: number } | null;
  role: 'user' | 'admin';
  privacy_accepted: boolean;
  postal_code: string | null;
  /** Solo en el perfil de otra persona, con la sesión iniciada. */
  blocked_by_me?: boolean;
}

/** POST /auth/token: the only response that is not wrapped in `data`. */
export interface TokenResponse {
  token: string;
  is_new_user: boolean;
  user: OwnUser;
}

/** Most responses come wrapped in `data`. */
export interface ApiData<T> {
  data: T;
}

// export type OfferStatus = 'pending' | 'accepted' | 'rejected' | 'cancelled' | 'completed';
// Faltaba counteroffer, que la API también devuelve - Laurence
export type OfferStatus =
  'pending' | 'counteroffer' | 'accepted' | 'rejected' | 'cancelled' | 'completed';

export interface Language {
  code: string;
  name: string;
}

export interface Category {
  code: string;
  name: string;
}

export interface Paginated<T> {
  data: T[];
  links: {
    first: string | null;
    last: string | null;
    prev: string | null;
    next: string | null;
  };
  meta: {
    current_page: number;
    from: number | null;
    last_page: number;
    per_page: number;
    to: number | null;
    total: number;
  };
}

export interface AdminUser {
  id: number;
  username: string;
  photo_url: string | null;
  email: string;
  status: AccountStatus;
  role: 'user' | 'admin';
  created_at: string;
  books_count: number;
  average_rating: number | null;
  strikes: number;
}

export interface UpdatePerfilDto {
  description?: string | null;
  postal_code?: string | null;
  location?: { latitude: number; longitude: number } | null;
}

export interface AdminUserFilter {
  page?: number;
  q?: string;
  status?: AccountStatus | '';
}

export interface UserSummary {
  id: number;
  username: string;
  photo_url: string | null;
}

export interface AdminUserBook {
  id: number;
  title: string;
  author: string;
  cover_url: string | null;

  status: string;
  created_at: string;
}

export interface AdminRating {
  id: number;
  offer_id: number;
  rater: UserSummary;
  score: number;
  comment: string | null;
  is_published: boolean;
  created_at: string;
}

export interface AdminAction {
  action: string;
  admin: UserSummary;
  reason: string | null;
  created_at: string;
}

export interface AdminUserDetail extends AdminUser {
  books: AdminUserBook[];
  ratings: AdminRating[];
  actions: AdminAction[];
  reports_received: AdminReport[];
}

export interface CatalogOption {
  code: string;
  name: string;
}

export interface CatalogBook {
  id: number;
  title: string;
  author: string;
  cover_image_url?: string | null;
  cover_url?: string | null;
  categories?: CatalogOption[];
  photos?: { id?: number; url?: string }[];
  language?: CatalogOption | null;
  binding_type?: CatalogOption | null;
  condition?: CatalogOption | null;
  defects?: CatalogOption[];
  is_donation?: boolean;
  distance_km?: number | null;
  status?: string;
}

/** A title, however many people have it (GET /catalog/autocomplete and /catalog/popular). */
export interface BookSuggestion {
  title: string;
  author: string;
  cover_url: string | null;
  /** How many people have it. */
  copies: number;
  /** null when there are several copies: there isn't a single book to open. */
  book_id: number | null;
}

export interface BookSuggestions {
  data: BookSuggestion[];
  /** Every book found, the same number as the catalogue's. */
  meta: { total: number };
}

/** GET /catalog/map: a book on the map, at its owner's approximate location. */
export interface MapMarker {
  book_id: number;
  title: string;
  cover_url: string | null;
  status: BookStatus;
  location: { latitude: number; longitude: number };
}

export interface CatalogFilters {
  page?: number;
  q?: string;
  category?: string[];
  language?: string[];
  min_condition?: string;
  binding_type?: string[];
  has_defects?: boolean;
  exclude_defects?: string[];
  is_donation?: boolean;
  max_distance?: number;
  sort?: 'distance' | 'newest' | 'title';
}

export interface Paginated<T> {
  data: T[];
  links: {
    first: string | null;
    last: string | null;
    prev: string | null;
    next: string | null;
  };
  meta: {
    current_page: number;
    from: number | null;
    last_page: number;
    per_page: number;
    to: number | null;
    total: number;
  };
}

export interface BookOwner {
  id: number;
  username: string;
  photo_url: string | null;
  description?: string | null;
  languages?: string[];
  average_rating: number | null;
  ratings_count: number;
  exchanges_count: number;
  member_since?: string;
  blocked_by_me?: boolean;
}

export interface BookDetail extends CatalogBook {
  isbn: string | null;
  publisher: string | null;
  publication_year: number | null;
  publication_place: string | null;
  edition_name: string | null;
  page_count: number | null;
  dimensions: string | null;
  weight: number | null;
  notes: string | null;
  status: BookStatus;
  owner: BookOwner;
  is_mine?: boolean;
  created_at: string;
}

export type AccountStatus = 'active' | 'suspended' | 'deleted';

export type BookStatus =
  'available' | 'locked' | 'reserved' | 'delivered' | 'paused' | 'hidden' | 'withdrawn';

export interface BookPhoto {
  id: number;
  url: string;
}

export interface CodigoNombre {
  code: string;
  name: string;
}

export interface AdminBook {
  id: number;
  isbn: string | null;
  title: string;
  author: string;
  publisher: string | null;
  publication_year: number | null;
  edition_name: string | null;
  publication_place: string | null;
  page_count: number | null;
  dimensions: string | null;
  weight: number | null;
  cover_url: string | null;
  categories: Category[];
  language: Language;
  binding_type: CodigoNombre;
  condition: CodigoNombre;
  defects: CodigoNombre[];
  is_donation: boolean;
  notes: string | null;
  photos: BookPhoto[];
  status: BookStatus;
  owner: UserSummary;
  created_at: string;
  is_mine: boolean;
}

export interface AdminBookFilter {
  page?: number;
  q?: string;
  status?: BookStatus | '';
}

export interface BookInput {
  isbn: string | null;
  title: string;
  author: string;
  publisher: string | null;
  publication_year: number | null;
  publication_place: string | null;
  edition_name: string | null;
  page_count: number | null;
  dimensions: string | null;
  weight: number | null;
  cover_url: string | null;
  categories: string[];
  language: string;
  binding_type: string;
  condition: string;
  defects: string[];
  is_donation: boolean;
  notes: string | null;
}

export interface IsbnLookup {
  found: boolean;
  isbn: string;
  title?: string;
  author?: string;
  publisher?: string | null;
  publication_year?: number | null;
  page_count?: number | null;
  cover_url?: string | null;
}

export interface PublicRating {
  id: number;
  offer_id: number;
  rater: UserSummary;
  score: number;
  comment: string | null;
  created_at: string;
}

/** POST /offers/{offer}/rating. */
export interface OwnRating extends PublicRating {
  /** RN-13: false until the other person rates too. */
  is_published: boolean;
}

export interface OfferBookSummary {
  id: number;
  title: string;
  cover_url: string | null;
  photos?: { url: string }[];
  owner?: BookOwner;
}

export interface OfferItem {
  id: number;
  status: OfferStatus;
  type: 'trade' | 'donation';
  requested_book: OfferBookSummary;
  offered_book: OfferBookSummary | null;
  requester: UserSummary;
  owner: UserSummary;
  message: string | null;
  can_rate?: boolean;
  /** null for an admin who is not a party. */
  delivery_confirmed_by_me?: boolean | null;
  delivery_confirmed_by_other?: boolean | null;
  unread_messages?: number | null;
  /** null once it is closed or accepted. */
  expires_at?: string | null;
  created_at: string;
  updated_at?: string;
}
// ---------------------------------------------------------------- chat (#70)

/** GET /offers/{offer}: the list item plus what the chat needs. The API sends more fields (see the contract). */
export interface Offer extends OfferItem {
  /** RN-14: rejected or cancelled (also expired). Messages can still be read, not written. */
  chat_read_only: boolean;
  /** null for an admin who is not a party. */
  unread_messages: number | null;
  expires_at: string | null;
  delivery_confirmed_by_me: boolean | null;
  delivery_confirmed_by_other: boolean | null;
  last_message?: LastMessage | null;

}

/** `text` is written by a person; the rest are offer events the front end shows as cards. */
export type MessageType =
  | 'text'
  | 'offer_created'
  | 'counteroffer'
  | 'accepted'
  | 'rejected'
  | 'cancelled'
  | 'delivery_confirmed'
  | 'completed'
  | 'rated';

export interface Message {
  id: number;
  offer_id: number;
  type: MessageType;
  /** Card data, e.g. { reason: 'expired' } or the counteroffer's book ids. */
  payload: Record<string, unknown> | null;
  /** null on the cards. */
  sender: UserSummary | null;
  body: string | null;
  created_at: string;
}

export interface LastMessage {
   type: MessageType;
   body: string | null;
   payload: Record<string, unknown> | null;
   sent_by_me: boolean;
   created_at: string;
 }

/** Cursor pagination (the chat): no page numbers or total, just the cursor for the next (older) page. */
export interface CursorPaginated<T> {
  data: T[];
  meta: {
    path: string;
    per_page: number;
    next_cursor: string | null;
    prev_cursor: string | null;
  };
}

/** GET /broadcasting/config: what Echo needs to connect to Reverb. null when the server has no Reverb. */
export interface RealtimeConfig {
  key: string;
  host: string;
  port: number;
  scheme: 'http' | 'https';
}

export interface AppNotification {
  id: string;
  type: string;
  text: string;
  link: {
    resource: 'offer' | 'chat' | 'book' | 'profile' | string;
    id: number | null;
  };
  read_at: string | null;
  created_at: string;
}

export type ReportStatus = 'open' | 'valid' | 'dismissed';
export interface ReportResolution {
  admin: UserSummary;
  reason: string;
  strike_added: boolean;
  resolved_at: string;
}

export interface ReportHistoryItem {
  id: number;
  reason: string;
  status: ReportStatus;
  strike_added: boolean;
  created_at: string;
}

export interface AdminReport {
  id: number;
  reporter: UserSummary;
  reported_user: AdminUser;
  reason: string;
  description: string | null;
  offer_id: number | null;
  status: ReportStatus;
  resolution: ReportResolution | null;
  created_at: string;
  reported_user_history?: ReportHistoryItem[];
}

export interface AdminReportFilter {
  page?: number;
  status?: ReportStatus | 'all';
  reason?: string;
  reported_user_id?: number;
  q?: string;
}

export interface ReportReason {
  code: string;
  name: string;
  requires_description: boolean;
}