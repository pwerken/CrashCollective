<script setup lang="ts">
import { nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';

type Bookmark = {
  id: number;
  deposit_type: string;
  crash_id: number | null;
  system_address: number | null;
  system_name: string;
  body_id: number | null;
  body_record_id: number;
  body_name: string;
  location_key: number;
  material: string | null;
  density: string | null;
  amount: string | null;
  rigs: number | null;
  commander: string;
  received_at: string;
};

type SystemSummary = {
  system_address: number | null;
  system_name: string;
  body_count: number;
  bookmark_count: number;
};

type BodySummary = {
  body_record_id: number;
  body_id: number | null;
  body_name: string;
  location_count: number;
  bookmark_count: number;
};

type LocationSummary = {
  location_key: number;
  bookmark_count: number;
};

type CursorCollection<T> = {
  data: T[];
  meta: {
    next_cursor: string | null;
    total_count: number;
  };
};

type Facets = {
  commodities: string[];
  densities: string[];
  amounts: string[];
  rigs: number[];
};

type ProblemResponse = {
  detail: string;
};

type Account = {
  id: number;
  commander_display_name: string | null;
};

type CrashRole = 'owner' | 'moderator' | 'member';

type Crash = {
  id: number;
  name: string;
  description: string | null;
  is_public: boolean;
  role: CrashRole;
};

type PendingCrashAction =
  | { type: 'create' }
  | { type: 'public-join'; crashId: number }
  | { type: 'token-join'; crashId: number; token: string };

type CrashMembership = {
  account_id: number;
  commander_display_name: string | null;
  role: CrashRole;
  created_at: string;
  shared_bookmark_count: number;
  last_shared_bookmark_updated_at: string | null;
};

type PublicCrash = {
  id: number;
  name: string;
  description: string | null;
  is_public: true;
  created_at: string;
};

type CrashJoinSettings = {
  link_enabled: boolean;
  link_requires_approval: boolean;
  public_join_enabled: boolean;
  public_join_requires_approval: boolean;
};

type CrashJoinToken = {
  id: number;
  crash_id: number;
  token_type: 'link' | 'code';
  use_policy: 'one-use' | 'time-limited' | 'permanent';
  expires_at: string | null;
  created_by: number;
  created_at: string;
};

type CreatedCrashJoinToken = CrashJoinToken & {
  token: string;
};

type CrashJoinRequest = {
  id: number;
  crash_id: number;
  account_id: number;
  method: 'link' | 'code' | 'public';
  status: 'pending' | 'approved' | 'rejected';
  requested_at: string;
  decided_at: string | null;
  decided_by: number | null;
};

type CrashSharing = {
  share_everything: boolean;
};

type ShareRuleTarget =
  | { target_type: 'system'; system_address: number }
  | { target_type: 'system'; system_name: string }
  | { target_type: 'body'; body_record_id: number }
  | {
      target_type: 'location';
      body_record_id: number;
      location_key: number;
    }
  | { target_type: 'source'; source_deposit_id: number };

type BookmarkShareTarget = {
  label: string;
  rule: ShareRuleTarget;
  scope: {
    system_address: number | null;
    system_name: string;
    body_record_id: number | null;
    location_key: number | null;
    source_deposit_id: number | null;
  };
};

type ShareIncludeRule = {
  id: number;
  target_type: 'system' | 'body' | 'location' | 'source';
  system_address: number | null;
  system_name: string | null;
  body_record_id: number | null;
  location_key: number | null;
  source_deposit_id: number | null;
};

type SessionResponse = {
  data: {
    authenticated: boolean;
    account?: Account;
  };
};

type PluginAccessKey = {
  access_key: string;
  issued_at: string;
};

type PluginAccessKeyResponse = {
  data: PluginAccessKey;
};

type Overview = {
  bookmark_count: number;
  system_count: number;
  crash_count: number;
  latest_received_at: string | null;
  plugin_key_active: boolean;
  recent_bookmarks: Bookmark[];
};

const pageSize = 25;
const appVersion = document
  .querySelector<HTMLMetaElement>('meta[name="app-version"]')
  ?.content ?? '0.1.0';
const route = useRoute();
const router = useRouter();
const authenticated = ref<boolean | null>(null);
const account = ref<Account | null>(null);
const signingOut = ref(false);
const activeView = ref<'overview' | 'search' | 'crashes' | 'settings'>('overview');
const pageHeading = ref<HTMLHeadingElement | null>(null);
const activeCrashPage = ref<
  | 'list'
  | 'create'
  | 'details'
  | 'members'
  | 'sharing'
  | 'access'
  | 'discover'
  | 'requests'
>('list');
const overview = ref<Overview | null>(null);
const loadingOverview = ref(false);
const savingPreferences = ref(false);
const loadingPluginKey = ref(false);
const changingPluginKey = ref(false);
const pluginKey = ref<PluginAccessKey | null>(null);
const showPluginKey = ref(false);
const commanderDisplayName = ref('');
const pendingCrashAction = ref<PendingCrashAction | null>(null);
const systemQuery = ref('');
const filters = ref({
  collection: 'all',
  commodity: '',
  density: '',
  amount: '',
  rigs: '',
});
const facets = ref<Facets>({
  commodities: [],
  densities: [],
  amounts: [],
  rigs: [],
});
const systems = ref<SystemSummary[]>([]);
const bodies = ref<BodySummary[]>([]);
const locations = ref<LocationSummary[]>([]);
const bookmarks = ref<Bookmark[]>([]);
const systemCursorHistory = ref<Array<string | null>>([null]);
const systemPage = ref(0);
const systemNextCursor = ref<string | null>(null);
const systemTotalCount = ref(0);
const openSystem = ref<SystemSummary | null>(null);
const openBody = ref<BodySummary | null>(null);
const openLocation = ref<LocationSummary | null>(null);
const loadingSystems = ref(true);
const loadingBodies = ref(false);
const loadingLocations = ref(false);
const loadingBookmarks = ref(false);
const loadingFacets = ref(false);
const removingId = ref<number | null>(null);
const bookmarkShareTarget = ref<BookmarkShareTarget | null>(null);
const selectedShareCrashIds = ref<number[]>([]);
const savingBookmarkShare = ref(false);
const bookmarkShareNotice = ref('');
const bookmarkShareRules = ref<Record<number, ShareIncludeRule[]>>({});
const bookmarkEverythingCrashIds = ref<number[]>([]);
const loadingBookmarkShareRules = ref(false);
const crashes = ref<Crash[]>([]);
const selectedCrash = ref<Crash | null>(null);
const selectedCrashBookmarkCount = ref(0);
const selectedCrashSystemCount = ref(0);
const crashMembers = ref<CrashMembership[]>([]);
const loadingCrashes = ref(false);
const loadingCrashMembers = ref(false);
const creatingCrash = ref(false);
const changingMembershipId = ref<number | null>(null);
const removingMembershipId = ref<number | null>(null);
const leavingCrash = ref(false);
const deletingCrash = ref(false);
const crashName = ref('');
const crashDescription = ref('');
const publicCrashes = ref<PublicCrash[]>([]);
const publicCrashQuery = ref('');
const publicCrashCursor = ref<string | null>(null);
const publicCrashCursorHistory = ref<Array<string | null>>([null]);
const publicCrashPage = ref(0);
const publicCrashTotalCount = ref(0);
const loadingPublicCrashes = ref(false);
const accountJoinRequests = ref<CrashJoinRequest[]>([]);
const loadingAccountJoinRequests = ref(false);
const joinCrashId = ref('');
const joinToken = ref('');
const joiningCrashId = ref<number | null>(null);
const selectedJoinSettings = ref<CrashJoinSettings | null>(null);
const loadingJoinSettings = ref(false);
const savingJoinSettings = ref(false);
const crashJoinTokens = ref<CrashJoinToken[]>([]);
const loadingJoinTokens = ref(false);
const creatingJoinToken = ref(false);
const revokingJoinTokenId = ref<number | null>(null);
const createdJoinToken = ref<CreatedCrashJoinToken | null>(null);
const joinTokenType = ref<'link' | 'code'>('link');
const joinTokenPolicy = ref<'one-use' | 'time-limited' | 'permanent'>(
  'one-use',
);
const joinTokenExpiryDate = ref('');
const joinTokenExpiryTime = ref('');
const crashJoinRequests = ref<CrashJoinRequest[]>([]);
const loadingCrashJoinRequests = ref(false);
const decidingJoinRequestId = ref<number | null>(null);
const crashSharing = ref<CrashSharing | null>(null);
const loadingCrashSharing = ref(false);
const savingCrashSharing = ref(false);
const shareIncludeRules = ref<ShareIncludeRule[]>([]);
const loadingShareIncludeRules = ref(false);
const addingShareIncludeRule = ref(false);
const removingShareIncludeRuleId = ref<number | null>(null);
const includeTargetType = ref<'system' | 'body' | 'location' | 'source'>(
  'source',
);
const includeSystemAddress = ref('');
const includeSystemName = ref('');
const includeBodyRecordId = ref('');
const includeLocationKey = ref('');
const includeSourceDepositId = ref('');
const error = ref('');
let refreshTimer: ReturnType<typeof setTimeout> | undefined;
let systemRequestId = 0;
let bodyRequestId = 0;
let locationRequestId = 0;
let bookmarkRequestId = 0;
let facetRequestId = 0;

function activeFilterQuery(): URLSearchParams {
  const query = new URLSearchParams();
  for (const [field, value] of Object.entries(filters.value)) {
    if (field === 'collection') {
      if (value === 'personal') {
        query.set('scope', 'personal');
      } else if (value.startsWith('crash:')) {
        query.set('scope', 'crash');
        query.set('crash_id', value.slice('crash:'.length));
      }
      continue;
    }
    if (value !== '') {
      query.set(field, value);
    }
  }

  return query;
}

async function fetchJson<T>(url: string): Promise<T> {
  const response = await fetch(url, {
    headers: { Accept: 'application/json' },
  });
  if (!response.ok) {
    if (response.status === 401) {
      authenticated.value = false;
      account.value = null;
    }
    const problem = (await response.json().catch(() => null)) as ProblemResponse | null;
    throw new Error(
      problem?.detail ?? `The server returned status ${response.status}.`,
    );
  }

  return await response.json() as T;
}

function csrfToken(): string {
  const token = document
    .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
    ?.content;
  if (token === undefined || token === '') {
    throw new Error('The page did not provide a CSRF token.');
  }

  return token;
}

function resetSettings(accountData: Account | null, clearPluginKey = true): void {
  commanderDisplayName.value = accountData?.commander_display_name ?? '';
  if (clearPluginKey) {
    pluginKey.value = null;
    showPluginKey.value = false;
  }
}

async function loadSession(): Promise<void> {
  try {
    const session = await fetchJson<SessionResponse>('/api/v1/session');
    authenticated.value = session.data.authenticated;
    account.value = session.data.account ?? null;
    resetSettings(account.value);
  } catch (cause) {
    authenticated.value = false;
    account.value = null;
    pendingCrashAction.value = null;
    activeView.value = 'overview';
    resetSettings(null);
    reportError(cause);
  }
}

async function signOut(): Promise<void> {
  signingOut.value = true;
  error.value = '';
  try {
    const response = await fetch('/api/v1/session', {
      method: 'DELETE',
      headers: {
        'X-CSRF-Token': csrfToken(),
      },
    });
    if (!response.ok) {
      const problem = (await response.json().catch(() => null)) as ProblemResponse | null;
      throw new Error(
        problem?.detail ?? `The server returned status ${response.status}.`,
      );
    }

    authenticated.value = false;
    account.value = null;
    pendingCrashAction.value = null;
    activeView.value = 'overview';
    resetSettings(null);
    closeHierarchy();
  } catch (cause) {
    reportError(cause);
  } finally {
    signingOut.value = false;
  }
}

async function loadPluginAccessKey(): Promise<void> {
  loadingPluginKey.value = true;
  error.value = '';
  try {
    const response = await fetch('/api/v1/account/plugin-access-key', {
      headers: { Accept: 'application/json' },
    });
    if (response.status === 404) {
      pluginKey.value = null;
      return;
    }
    if (!response.ok) {
      const problem = (await response.json().catch(() => null)) as ProblemResponse | null;
      throw new Error(
        problem?.detail ?? `The server returned status ${response.status}.`,
      );
    }

    pluginKey.value = (await response.json() as PluginAccessKeyResponse).data;
  } catch (cause) {
    reportError(cause);
  } finally {
    loadingPluginKey.value = false;
  }
}

async function openSettings(): Promise<void> {
  activeView.value = 'settings';
  resetSettings(account.value);
  await loadPluginAccessKey();
}

async function openOverview(): Promise<void> {
  pendingCrashAction.value = null;
  activeView.value = 'overview';
  pluginKey.value = null;
  showPluginKey.value = false;
  error.value = '';
  await loadOverview();
}

async function openSearch(): Promise<void> {
  pendingCrashAction.value = null;
  activeView.value = 'search';
  pluginKey.value = null;
  showPluginKey.value = false;
  error.value = '';
  closeHierarchy();
  await loadCrashes();
  await Promise.all([
    loadBookmarkShareRules(),
    loadSystemPage(),
    loadFacets(),
  ]);
}

async function openCrashes(): Promise<void> {
  pendingCrashAction.value = null;
  activeView.value = 'crashes';
  activeCrashPage.value = 'list';
  selectedCrash.value = null;
  pluginKey.value = null;
  showPluginKey.value = false;
  error.value = '';
  await Promise.all([loadCrashes(), loadAccountJoinRequests()]);
}

function openCrashList(): void {
  activeCrashPage.value = 'list';
  selectedCrash.value = null;
  error.value = '';
}

function resetFilters(): void {
  systemQuery.value = '';
  filters.value = {
    collection: 'all',
    commodity: '',
    density: '',
    amount: '',
    rigs: '',
  };
}

function openCreateCrash(): void {
  if (requireCommanderName({ type: 'create' })) {
    return;
  }
  activeCrashPage.value = 'create';
  selectedCrash.value = null;
  error.value = '';
}

async function openCrashDiscovery(): Promise<void> {
  activeCrashPage.value = 'discover';
  selectedCrash.value = null;
  publicCrashCursorHistory.value = [null];
  publicCrashPage.value = 0;
  publicCrashCursor.value = null;
  error.value = '';
  await loadPublicCrashes();
}

async function openAccountJoinRequests(): Promise<void> {
  activeCrashPage.value = 'requests';
  selectedCrash.value = null;
  error.value = '';
  await loadAccountJoinRequests();
}

async function closeSettings(): Promise<void> {
  pendingCrashAction.value = null;
  await openOverview();
}

async function loadOverview(): Promise<void> {
  loadingOverview.value = true;
  error.value = '';
  try {
    overview.value = (await fetchJson<{ data: Overview }>('/api/v1/overview')).data;
  } catch (cause) {
    reportError(cause);
  } finally {
    loadingOverview.value = false;
  }
}

async function loadCrashes(): Promise<void> {
  loadingCrashes.value = true;
  error.value = '';
  try {
    crashes.value = (
      await fetchJson<CursorCollection<Crash>>('/api/v1/crashes')
    ).data;
    const selected = crashes.value.find(
      crash => crash.id === selectedCrash.value?.id,
    );
    selectedCrash.value = selected ?? null;
    if (selectedCrash.value !== null) {
      await loadCrashMembers(selectedCrash.value);
    } else {
      crashMembers.value = [];
    }
  } catch (cause) {
    reportError(cause);
  } finally {
    loadingCrashes.value = false;
  }
}

async function loadPublicCrashes(): Promise<void> {
  loadingPublicCrashes.value = true;
  error.value = '';
  const query = new URLSearchParams({
    limit: String(pageSize),
    sort: 'name',
    direction: 'asc',
  });
  if (publicCrashQuery.value.trim() !== '') {
    query.set('query', publicCrashQuery.value.trim());
  }
  const cursor = publicCrashCursorHistory.value[publicCrashPage.value];
  if (cursor !== null) {
    query.set('cursor', cursor);
  }

  try {
    const result = await fetchJson<CursorCollection<PublicCrash>>(
      `/api/v1/public/crashes?${query.toString()}`,
    );
    publicCrashes.value = result.data;
    publicCrashCursor.value = result.meta.next_cursor;
    publicCrashTotalCount.value = result.meta.total_count;
  } catch (cause) {
    reportError(cause);
  } finally {
    loadingPublicCrashes.value = false;
  }
}

async function searchPublicCrashes(): Promise<void> {
  publicCrashCursorHistory.value = [null];
  publicCrashPage.value = 0;
  publicCrashCursor.value = null;
  await loadPublicCrashes();
}

async function nextPublicCrashPage(): Promise<void> {
  if (publicCrashCursor.value === null) {
    return;
  }
  if (publicCrashCursorHistory.value.length === publicCrashPage.value + 1) {
    publicCrashCursorHistory.value.push(publicCrashCursor.value);
  }
  publicCrashPage.value++;
  await loadPublicCrashes();
}

async function previousPublicCrashPage(): Promise<void> {
  if (publicCrashPage.value === 0) {
    return;
  }
  publicCrashPage.value--;
  await loadPublicCrashes();
}

async function loadAccountJoinRequests(): Promise<void> {
  loadingAccountJoinRequests.value = true;
  try {
    accountJoinRequests.value = (
      await fetchJson<CursorCollection<CrashJoinRequest>>(
        '/api/v1/account/join-requests',
      )
    ).data;
  } catch (cause) {
    reportError(cause);
  } finally {
    loadingAccountJoinRequests.value = false;
  }
}

async function createCrash(): Promise<void> {
  if (requireCommanderName({ type: 'create' })) {
    return;
  }
  if (crashName.value.trim() === '') {
    return;
  }

  creatingCrash.value = true;
  error.value = '';
  try {
    const response = await fetch('/api/v1/crashes', {
      method: 'POST',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrfToken(),
      },
      body: JSON.stringify({
        name: crashName.value.trim(),
        description: crashDescription.value.trim() || null,
      }),
    });
    if (!response.ok) {
      throw await responseProblem(response);
    }

    const created = (await response.json() as { data: Crash }).data;
    crashName.value = '';
    crashDescription.value = '';
    crashes.value.push(created);
    crashes.value.sort((left, right) => left.name.localeCompare(right.name));
    await selectCrash(created);
  } catch (cause) {
    reportError(cause);
  } finally {
    creatingCrash.value = false;
  }
}

async function selectCrash(crash: Crash): Promise<void> {
  selectedCrash.value = crash;
  activeCrashPage.value = 'details';
  createdJoinToken.value = null;
  await loadCrashMembers(crash);
  await Promise.all([
    loadCrashOverviewStats(crash),
    loadCrashSharing(crash),
    loadShareIncludeRules(crash),
  ]);
  if (canManageCrash()) {
    await Promise.all([
      loadCrashJoinSettings(crash),
      loadCrashJoinTokens(crash),
      loadCrashJoinRequests(crash),
    ]);
  }
}

async function loadCrashOverviewStats(crash: Crash): Promise<void> {
  try {
    const [bookmarks, systems] = await Promise.all([
      fetchJson<CursorCollection<Bookmark>>(
        `/api/v1/bookmarks?scope=crash&crash_id=${crash.id}&limit=1`,
      ),
      fetchJson<CursorCollection<SystemSummary>>(
        `/api/v1/systems?scope=crash&crash_id=${crash.id}&limit=1`,
      ),
    ]);
    if (selectedCrash.value?.id === crash.id) {
      selectedCrashBookmarkCount.value = bookmarks.meta.total_count;
      selectedCrashSystemCount.value = systems.meta.total_count;
    }
  } catch (cause) {
    reportError(cause);
  }
}

function openCrashAction(
  page: 'members' | 'sharing' | 'access',
): void {
  activeCrashPage.value = page;
}

async function loadCrashMembers(crash: Crash): Promise<void> {
  loadingCrashMembers.value = true;
  error.value = '';
  try {
    const result = await fetchJson<CursorCollection<CrashMembership>>(
      `/api/v1/crashes/${crash.id}/members`,
    );
    if (selectedCrash.value?.id === crash.id) {
      crashMembers.value = result.data;
    }
  } catch (cause) {
    reportError(cause);
  } finally {
    if (selectedCrash.value?.id === crash.id) {
      loadingCrashMembers.value = false;
    }
  }
}

async function loadCrashSharing(crash: Crash): Promise<void> {
  loadingCrashSharing.value = true;
  try {
    crashSharing.value = (
      await fetchJson<{ data: CrashSharing }>(
        `/api/v1/crashes/${crash.id}/sharing`,
      )
    ).data;
  } catch (cause) {
    reportError(cause);
  } finally {
    loadingCrashSharing.value = false;
  }
}

async function saveCrashSharing(): Promise<void> {
  const crash = selectedCrash.value;
  if (crash === null || crashSharing.value === null) {
    return;
  }
  savingCrashSharing.value = true;
  error.value = '';
  try {
    const response = await fetch(`/api/v1/crashes/${crash.id}/sharing`, {
      method: 'PUT',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrfToken(),
      },
      body: JSON.stringify(crashSharing.value),
    });
    if (!response.ok) {
      throw await responseProblem(response);
    }
    crashSharing.value = (await response.json() as { data: CrashSharing }).data;
  } catch (cause) {
    reportError(cause);
  } finally {
    savingCrashSharing.value = false;
  }
}

async function loadShareIncludeRules(crash: Crash): Promise<void> {
  loadingShareIncludeRules.value = true;
  try {
    shareIncludeRules.value = (
      await fetchJson<CursorCollection<ShareIncludeRule>>(
        `/api/v1/crashes/${crash.id}/sharing/include-rules`,
      )
    ).data;
  } catch (cause) {
    reportError(cause);
  } finally {
    loadingShareIncludeRules.value = false;
  }
}

async function addShareIncludeRule(): Promise<void> {
  const crash = selectedCrash.value;
  if (crash === null) {
    return;
  }
  const body: Record<string, string | number> = {
    target_type: includeTargetType.value,
  };
  if (includeTargetType.value === 'system') {
    if (includeSystemAddress.value.trim() !== '') {
      const address = Number(includeSystemAddress.value);
      if (!Number.isInteger(address) || address < 0) {
        error.value = 'Enter a non-negative system address.';
        return;
      }
      body.system_address = address;
    } else if (includeSystemName.value.trim() !== '') {
      body.system_name = includeSystemName.value.trim();
    } else {
      error.value = 'Enter a system address or name.';
      return;
    }
  } else if (includeTargetType.value === 'body') {
    const bodyId = Number(includeBodyRecordId.value);
    if (!Number.isInteger(bodyId) || bodyId < 1) {
      error.value = 'Enter a valid body record ID.';
      return;
    }
    body.body_record_id = bodyId;
  } else if (includeTargetType.value === 'location') {
    const bodyId = Number(includeBodyRecordId.value);
    const location = Number(includeLocationKey.value);
    if (
      !Number.isInteger(bodyId)
      || bodyId < 1
      || !Number.isInteger(location)
      || location < 1
    ) {
      error.value = 'Enter a valid body record ID and location.';
      return;
    }
    body.body_record_id = bodyId;
    body.location_key = location;
  } else {
    const sourceId = Number(includeSourceDepositId.value);
    if (!Number.isInteger(sourceId) || sourceId < 1) {
      error.value = 'Enter a valid source bookmark ID.';
      return;
    }
    body.source_deposit_id = sourceId;
  }

  addingShareIncludeRule.value = true;
  error.value = '';
  try {
    const response = await fetch(
      `/api/v1/crashes/${crash.id}/sharing/include-rules`,
      {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken(),
        },
        body: JSON.stringify(body),
      },
    );
    if (!response.ok) {
      throw await responseProblem(response);
    }
    shareIncludeRules.value.push(
      (await response.json() as { data: ShareIncludeRule }).data,
    );
  } catch (cause) {
    reportError(cause);
  } finally {
    addingShareIncludeRule.value = false;
  }
}

async function removeShareIncludeRule(rule: ShareIncludeRule): Promise<void> {
  const crash = selectedCrash.value;
  if (crash === null || !window.confirm('Remove this include rule?')) {
    return;
  }
  removingShareIncludeRuleId.value = rule.id;
  error.value = '';
  try {
    const response = await fetch(
      `/api/v1/crashes/${crash.id}/sharing/include-rules/${rule.id}`,
      {
        method: 'DELETE',
        headers: { 'X-CSRF-Token': csrfToken() },
      },
    );
    if (!response.ok) {
      throw await responseProblem(response);
    }
    shareIncludeRules.value = shareIncludeRules.value.filter(
      current => current.id !== rule.id,
    );
  } catch (cause) {
    reportError(cause);
  } finally {
    removingShareIncludeRuleId.value = null;
  }
}

function includeRuleSummary(rule: ShareIncludeRule): string {
  if (rule.target_type === 'system') {
    return rule.system_address === null
      ? `System ${rule.system_name}`
      : `System address ${rule.system_address}`;
  }
  if (rule.target_type === 'body') {
    return `Body record ${rule.body_record_id}`;
  }
  if (rule.target_type === 'location') {
    return `Body record ${rule.body_record_id}, location ${rule.location_key}`;
  }

  return `Bookmark ${rule.source_deposit_id}`;
}

async function submitPublicJoin(crash: PublicCrash): Promise<void> {
  if (
    requireCommanderName({ type: 'public-join', crashId: crash.id })
  ) {
    return;
  }
  await submitJoin(crash.id, { method: 'public' });
}

async function submitTokenJoin(): Promise<void> {
  const crashId = Number(joinCrashId.value);
  if (
    !Number.isInteger(crashId)
    || crashId < 1
    || joinToken.value.trim() === ''
  ) {
    error.value = 'Enter a positive crash ID and a join link or code.';
    return;
  }
  const crash = Number(joinCrashId.value);
  if (
    requireCommanderName({
      type: 'token-join',
      crashId: crash,
      token: joinToken.value.trim(),
    })
  ) {
    return;
  }
  await submitJoin(crashId, {
    method: 'token',
    token: joinToken.value.trim(),
  });
}

async function submitJoin(
  crashId: number,
  body: { method: 'public' } | { method: 'token'; token: string },
): Promise<void> {
  joiningCrashId.value = crashId;
  error.value = '';
  try {
    const response = await fetch(`/api/v1/crashes/${crashId}/join-requests`, {
      method: 'POST',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrfToken(),
      },
      body: JSON.stringify(body),
    });
    if (!response.ok) {
      throw await responseProblem(response);
    }
    const request = (await response.json() as { data: CrashJoinRequest }).data;
    joinToken.value = '';
    sessionStorage.removeItem('CrashCollective.pendingJoin');
    if (request.status === 'approved') {
      await loadCrashes();
      const joined = crashes.value.find(crash => crash.id === crashId);
      if (joined !== undefined) {
        await selectCrash(joined);
      } else {
        activeCrashPage.value = 'list';
      }
    } else {
      await loadAccountJoinRequests();
      activeCrashPage.value = 'requests';
    }
  } catch (cause) {
    reportError(cause);
  } finally {
    joiningCrashId.value = null;
  }
}

function selectJoinTokenExpiryDate(event: Event): void {
  joinTokenExpiryDate.value = (event.target as HTMLInputElement).value;
  if (
    joinTokenExpiryDate.value !== ''
    && joinTokenExpiryTime.value === ''
  ) {
    joinTokenExpiryTime.value = '23:59:59';
  }
}

function parseExpiry(dateValue: string, timeValue: string): Date | null {
  if (
    !/^\d{4}-\d{2}-\d{2}$/.test(dateValue)
    || !/^([01]\d|2[0-3]):[0-5]\d:[0-5]\d$/.test(timeValue)
  ) {
    return null;
  }

  const date = new Date(`${dateValue}T${timeValue}`);
  if (Number.isNaN(date.getTime())) {
    return null;
  }

  const [year, month, day] = dateValue.split('-').map(Number);
  const [hour, minute, second] = timeValue.split(':').map(Number);
  if (
    date.getFullYear() !== year
    || date.getMonth() !== month - 1
    || date.getDate() !== day
    || date.getHours() !== hour
    || date.getMinutes() !== minute
    || date.getSeconds() !== second
  ) {
    return null;
  }

  return date;
}

async function loadCrashJoinSettings(crash: Crash): Promise<void> {
  loadingJoinSettings.value = true;
  try {
    selectedJoinSettings.value = (
      await fetchJson<{ data: CrashJoinSettings }>(
        `/api/v1/crashes/${crash.id}/join-settings`,
      )
    ).data;
  } catch (cause) {
    reportError(cause);
  } finally {
    loadingJoinSettings.value = false;
  }
}

async function saveCrashJoinSettings(): Promise<void> {
  const crash = selectedCrash.value;
  if (crash === null || selectedJoinSettings.value === null) {
    return;
  }
  savingJoinSettings.value = true;
  error.value = '';
  try {
    const response = await fetch(
      `/api/v1/crashes/${crash.id}/join-settings`,
      {
        method: 'PUT',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken(),
        },
        body: JSON.stringify(selectedJoinSettings.value),
      },
    );
    if (!response.ok) {
      throw await responseProblem(response);
    }
    selectedJoinSettings.value = (
      await response.json() as { data: CrashJoinSettings }
    ).data;
    crash.is_public = selectedJoinSettings.value.public_join_enabled;
  } catch (cause) {
    reportError(cause);
  } finally {
    savingJoinSettings.value = false;
  }
}

async function loadCrashJoinTokens(crash: Crash): Promise<void> {
  loadingJoinTokens.value = true;
  try {
    crashJoinTokens.value = (
      await fetchJson<CursorCollection<CrashJoinToken>>(
        `/api/v1/crashes/${crash.id}/join-tokens`,
      )
    ).data;
  } catch (cause) {
    reportError(cause);
  } finally {
    loadingJoinTokens.value = false;
  }
}

async function createCrashJoinToken(): Promise<void> {
  const crash = selectedCrash.value;
  if (crash === null) {
    return;
  }
  let expiry: Date | null = null;
  if (joinTokenPolicy.value === 'time-limited') {
    expiry = parseExpiry(
      joinTokenExpiryDate.value,
      joinTokenExpiryTime.value,
    );
    if (expiry === null) {
      error.value = 'Choose a valid expiry date and time.';
      return;
    }
    if (expiry.getTime() <= Date.now()) {
      error.value = 'The expiry shall be in the future.';
      return;
    }
  }

  creatingJoinToken.value = true;
  error.value = '';
  try {
    const body: {
      token_type: 'link' | 'code';
      use_policy: 'one-use' | 'time-limited' | 'permanent';
      expires_at?: string;
    } = {
      token_type: joinTokenType.value,
      use_policy: joinTokenPolicy.value,
    };
    if (
      joinTokenPolicy.value === 'time-limited'
      && expiry !== null
    ) {
      body.expires_at = expiry.toISOString();
    }
    const response = await fetch(`/api/v1/crashes/${crash.id}/join-tokens`, {
      method: 'POST',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrfToken(),
      },
      body: JSON.stringify(body),
    });
    if (!response.ok) {
      throw await responseProblem(response);
    }
    createdJoinToken.value = (
      await response.json() as { data: CreatedCrashJoinToken }
    ).data;
    crashJoinTokens.value.push(createdJoinToken.value);
  } catch (cause) {
    reportError(cause);
  } finally {
    creatingJoinToken.value = false;
  }
}

async function copyCreatedJoinToken(): Promise<void> {
  if (createdJoinToken.value === null) {
    return;
  }
  try {
    await navigator.clipboard.writeText(createdJoinToken.value.token);
  } catch (cause) {
    reportError(cause);
  }
}

function directJoinUrl(token: CreatedCrashJoinToken): string {
  const url = new URL(window.location.href);
  url.search = '';
  url.hash = '';
  url.searchParams.set('crash', String(token.crash_id));
  url.searchParams.set('token', token.token);
  return url.toString();
}

async function copyDirectJoinUrl(): Promise<void> {
  if (createdJoinToken.value === null) {
    return;
  }
  try {
    await navigator.clipboard.writeText(directJoinUrl(createdJoinToken.value));
  } catch (cause) {
    reportError(cause);
  }
}

async function revokeCrashJoinToken(token: CrashJoinToken): Promise<void> {
  const crash = selectedCrash.value;
  if (
    crash === null
    || !window.confirm(`Revoke this ${token.token_type} token?`)
  ) {
    return;
  }
  revokingJoinTokenId.value = token.id;
  error.value = '';
  try {
    const response = await fetch(
      `/api/v1/crashes/${crash.id}/join-tokens/${token.id}`,
      {
        method: 'DELETE',
        headers: { 'X-CSRF-Token': csrfToken() },
      },
    );
    if (!response.ok) {
      throw await responseProblem(response);
    }
    crashJoinTokens.value = crashJoinTokens.value.filter(
      current => current.id !== token.id,
    );
    if (createdJoinToken.value?.id === token.id) {
      createdJoinToken.value = null;
    }
  } catch (cause) {
    reportError(cause);
  } finally {
    revokingJoinTokenId.value = null;
  }
}

async function loadCrashJoinRequests(crash: Crash): Promise<void> {
  loadingCrashJoinRequests.value = true;
  try {
    crashJoinRequests.value = (
      await fetchJson<CursorCollection<CrashJoinRequest>>(
        `/api/v1/crashes/${crash.id}/join-requests`,
      )
    ).data;
  } catch (cause) {
    reportError(cause);
  } finally {
    loadingCrashJoinRequests.value = false;
  }
}

async function decideCrashJoinRequest(
  request: CrashJoinRequest,
  status: 'approved' | 'rejected',
): Promise<void> {
  const crash = selectedCrash.value;
  if (crash === null) {
    return;
  }
  decidingJoinRequestId.value = request.id;
  error.value = '';
  try {
    const response = await fetch(
      `/api/v1/crashes/${crash.id}/join-requests/${request.id}`,
      {
        method: 'PATCH',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken(),
        },
        body: JSON.stringify({ status }),
      },
    );
    if (!response.ok) {
      throw await responseProblem(response);
    }
    const updated = (
      await response.json() as { data: CrashJoinRequest }
    ).data;
    const index = crashJoinRequests.value.findIndex(
      current => current.id === updated.id,
    );
    if (index >= 0) {
      crashJoinRequests.value[index] = updated;
    }
    if (status === 'approved') {
      await loadCrashMembers(crash);
    }
  } catch (cause) {
    reportError(cause);
  } finally {
    decidingJoinRequestId.value = null;
  }
}

async function changeMembershipRole(
  membership: CrashMembership,
  event: Event,
): Promise<void> {
  const crash = selectedCrash.value;
  const select = event.target as HTMLSelectElement;
  const role = select.value;
  if (
    crash === null
    || (role !== 'member' && role !== 'moderator' && role !== 'owner')
    || role === membership.role
  ) {
    return;
  }
  if (
    role === 'owner'
    && !window.confirm(
      `Transfer ownership of ${crash.name} to account ${membership.account_id}?`,
    )
  ) {
    select.value = membership.role;
    return;
  }

  changingMembershipId.value = membership.account_id;
  error.value = '';
  try {
    const response = await fetch(
      `/api/v1/crashes/${crash.id}/members/${membership.account_id}`,
      {
        method: 'PATCH',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken(),
        },
        body: JSON.stringify({ role }),
      },
    );
    if (!response.ok) {
      throw await responseProblem(response);
    }

    const updated = (
      await response.json() as { data: CrashMembership }
    ).data;
    if (role === 'owner') {
      await loadCrashes();
    } else {
      membership.role = updated.role;
    }
  } catch (cause) {
    select.value = membership.role;
    reportError(cause);
  } finally {
    changingMembershipId.value = null;
  }
}

async function removeCrashMember(membership: CrashMembership): Promise<void> {
  const crash = selectedCrash.value;
  if (
    crash === null
    || !window.confirm(`Remove account ${membership.account_id} from ${crash.name}?`)
  ) {
    return;
  }

  removingMembershipId.value = membership.account_id;
  error.value = '';
  try {
    const response = await fetch(
      `/api/v1/crashes/${crash.id}/members/${membership.account_id}`,
      {
        method: 'DELETE',
        headers: {
          'X-CSRF-Token': csrfToken(),
        },
      },
    );
    if (!response.ok) {
      throw await responseProblem(response);
    }

    crashMembers.value = crashMembers.value.filter(
      member => member.account_id !== membership.account_id,
    );
  } catch (cause) {
    reportError(cause);
  } finally {
    removingMembershipId.value = null;
  }
}

async function leaveCrash(): Promise<void> {
  const crash = selectedCrash.value;
  if (
    crash === null
    || crash.role === 'owner'
    || !window.confirm(`Leave ${crash.name}?`)
  ) {
    return;
  }

  leavingCrash.value = true;
  error.value = '';
  try {
    const response = await fetch(`/api/v1/crashes/${crash.id}/members/current`, {
      method: 'DELETE',
      headers: {
        'X-CSRF-Token': csrfToken(),
      },
    });
    if (!response.ok) {
      throw await responseProblem(response);
    }

    selectedCrash.value = null;
    await loadCrashes();
    activeCrashPage.value = 'list';
  } catch (cause) {
    reportError(cause);
  } finally {
    leavingCrash.value = false;
  }
}

async function deleteCrash(): Promise<void> {
  const crash = selectedCrash.value;
  if (
    crash === null
    || crash.role !== 'owner'
    || crashMembers.value.length !== 1
    || !window.confirm(
      `Delete ${crash.name}? This action cannot be undone.`,
    )
  ) {
    return;
  }

  deletingCrash.value = true;
  error.value = '';
  try {
    const response = await fetch(`/api/v1/crashes/${crash.id}`, {
      method: 'DELETE',
      headers: {
        'X-CSRF-Token': csrfToken(),
      },
    });
    if (!response.ok) {
      throw await responseProblem(response);
    }

    selectedCrash.value = null;
    await loadCrashes();
    activeCrashPage.value = 'list';
  } catch (cause) {
    reportError(cause);
  } finally {
    deletingCrash.value = false;
  }
}

async function responseProblem(response: Response): Promise<Error> {
  const problem = (await response.json().catch(() => null)) as ProblemResponse | null;

  return new Error(
    problem?.detail ?? `The server returned status ${response.status}.`,
  );
}

function canManageCrash(): boolean {
  return selectedCrash.value?.role === 'owner'
    || selectedCrash.value?.role === 'moderator';
}

async function savePreferences(): Promise<void> {
  const existingName = account.value?.commander_display_name;
  const nextName = commanderDisplayName.value.trim();
  if (existingName !== null && existingName !== undefined && nextName === '') {
    error.value = 'The commander display name cannot be blank.';
    return;
  }
  if (nextName === '') {
    return;
  }
  const update = { commander_display_name: nextName };

  savingPreferences.value = true;
  error.value = '';
  try {
    const response = await fetch('/api/v1/account', {
      method: 'PATCH',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrfToken(),
      },
      body: JSON.stringify(update),
    });
    if (!response.ok) {
      const problem = (await response.json().catch(() => null)) as ProblemResponse | null;
      throw new Error(
        problem?.detail ?? `The server returned status ${response.status}.`,
      );
    }

    account.value = (await response.json() as { data: Account }).data;
    resetSettings(account.value, false);
    await resumePendingCrashAction();
  } catch (cause) {
    reportError(cause);
  } finally {
    savingPreferences.value = false;
  }
}

async function generatePluginAccessKey(): Promise<void> {
  if (pluginKey.value !== null) {
    return;
  }

  changingPluginKey.value = true;
  error.value = '';
  try {
    const response = await fetch('/api/v1/account/plugin-access-key', {
      method: 'POST',
      headers: {
        Accept: 'application/json',
        'X-CSRF-Token': csrfToken(),
      },
    });
    if (!response.ok) {
      const problem = (await response.json().catch(() => null)) as ProblemResponse | null;
      throw new Error(
        problem?.detail ?? `The server returned status ${response.status}.`,
      );
    }

    pluginKey.value = (await response.json() as PluginAccessKeyResponse).data;
    showPluginKey.value = true;
  } catch (cause) {
    reportError(cause);
  } finally {
    changingPluginKey.value = false;
  }
}

async function revokePluginAccessKey(): Promise<void> {
  if (
    pluginKey.value === null
    || !window.confirm(
      'Revoke the plugin access key? RhinoSpotter will stop synchronizing until a new key is configured.',
    )
  ) {
    return;
  }

  changingPluginKey.value = true;
  error.value = '';
  try {
    const response = await fetch('/api/v1/account/plugin-access-key', {
      method: 'DELETE',
      headers: {
        'X-CSRF-Token': csrfToken(),
      },
    });
    if (!response.ok) {
      const problem = (await response.json().catch(() => null)) as ProblemResponse | null;
      throw new Error(
        problem?.detail ?? `The server returned status ${response.status}.`,
      );
    }

    pluginKey.value = null;
    showPluginKey.value = false;
  } catch (cause) {
    reportError(cause);
  } finally {
    changingPluginKey.value = false;
  }
}

async function copyPluginAccessKey(): Promise<void> {
  if (pluginKey.value === null) {
    return;
  }
  try {
    await navigator.clipboard.writeText(pluginKey.value.access_key);
  } catch (cause) {
    reportError(cause);
  }
}

function reportError(cause: unknown): void {
  error.value = cause instanceof Error
    ? cause.message
    : 'The bookmark browser could not be loaded.';
}

async function loadFacets(): Promise<void> {
  const currentRequest = ++facetRequestId;
  loadingFacets.value = true;
  const query = activeFilterQuery();
  if (systemQuery.value.trim() !== '') {
    query.set('system_name', systemQuery.value.trim());
  }

  try {
    const result = await fetchJson<{ data: Facets }>(
      `/api/v1/bookmark-facets?${query.toString()}`,
    );
    if (currentRequest === facetRequestId) {
      facets.value = result.data;
    }
  } catch (cause) {
    if (currentRequest === facetRequestId) {
      reportError(cause);
    }
  } finally {
    if (currentRequest === facetRequestId) {
      loadingFacets.value = false;
    }
  }
}

async function loadSystemPage(): Promise<void> {
  const currentRequest = ++systemRequestId;
  loadingSystems.value = true;
  error.value = '';
  const query = activeFilterQuery();
  query.set('limit', String(pageSize));
  if (systemQuery.value.trim() !== '') {
    query.set('query', systemQuery.value.trim());
  }
  const cursor = systemCursorHistory.value[systemPage.value];
  if (cursor !== null) {
    query.set('cursor', cursor);
  }

  try {
    const result = await fetchJson<CursorCollection<SystemSummary>>(
      `/api/v1/systems?${query.toString()}`,
    );
    if (currentRequest !== systemRequestId) {
      return;
    }
    systems.value = result.data;
    systemNextCursor.value = result.meta.next_cursor;
    systemTotalCount.value = result.meta.total_count;
  } catch (cause) {
    if (currentRequest === systemRequestId) {
      reportError(cause);
    }
  } finally {
    if (currentRequest === systemRequestId) {
      loadingSystems.value = false;
    }
  }
}

function systemParams(system: SystemSummary): URLSearchParams {
  const query = activeFilterQuery();
  if (system.system_address !== null) {
    query.set('system_address', String(system.system_address));
  } else {
    query.set('system_name', system.system_name);
  }

  return query;
}

async function loadBodyPage(): Promise<void> {
  if (openSystem.value === null) {
    return;
  }
  const currentRequest = ++bodyRequestId;
  loadingBodies.value = true;
  error.value = '';
  const query = systemParams(openSystem.value);

  try {
    const result = await fetchJson<CursorCollection<BodySummary>>(
      `/api/v1/bodies?${query.toString()}`,
    );
    if (currentRequest === bodyRequestId) {
      bodies.value = result.data;
    }
  } catch (cause) {
    if (currentRequest === bodyRequestId) {
      reportError(cause);
    }
  } finally {
    if (currentRequest === bodyRequestId) {
      loadingBodies.value = false;
    }
  }
}

async function loadLocationPage(): Promise<void> {
  if (openBody.value === null) {
    return;
  }
  const currentRequest = ++locationRequestId;
  loadingLocations.value = true;
  error.value = '';
  const query = activeFilterQuery();

  try {
    const result = await fetchJson<CursorCollection<LocationSummary>>(
      `/api/v1/bodies/${openBody.value.body_record_id}/locations?${query.toString()}`,
    );
    if (currentRequest === locationRequestId) {
      locations.value = result.data;
    }
  } catch (cause) {
    if (currentRequest === locationRequestId) {
      reportError(cause);
    }
  } finally {
    if (currentRequest === locationRequestId) {
      loadingLocations.value = false;
    }
  }
}

async function loadBookmarkPage(): Promise<void> {
  if (openBody.value === null || openLocation.value === null) {
    return;
  }
  const currentRequest = ++bookmarkRequestId;
  loadingBookmarks.value = true;
  error.value = '';
  const query = activeFilterQuery();
  query.set('body_record_id', String(openBody.value.body_record_id));
  query.set('location_key', String(openLocation.value.location_key));
  query.set('limit', '100');

  try {
    const rows: Bookmark[] = [];
    let cursor: string | null = null;
    do {
      if (cursor === null) {
        query.delete('cursor');
      } else {
        query.set('cursor', cursor);
      }
      const result = await fetchJson<CursorCollection<Bookmark>>(
        `/api/v1/bookmarks?${query.toString()}`,
      );
      if (currentRequest !== bookmarkRequestId) {
        return;
      }
      rows.push(...result.data);
      cursor = result.meta.next_cursor;
    } while (cursor !== null);
    if (currentRequest === bookmarkRequestId) {
      bookmarks.value = rows;
    }
  } catch (cause) {
    if (currentRequest === bookmarkRequestId) {
      reportError(cause);
    }
  } finally {
    if (currentRequest === bookmarkRequestId) {
      loadingBookmarks.value = false;
    }
  }
}

function closeLocations(): void {
  ++locationRequestId;
  ++bookmarkRequestId;
  openLocation.value = null;
  locations.value = [];
  bookmarks.value = [];
}

function closeBodies(): void {
  ++bodyRequestId;
  openBody.value = null;
  bodies.value = [];
  closeLocations();
}

function closeHierarchy(): void {
  openSystem.value = null;
  closeBodies();
}

function requireCommanderName(action: PendingCrashAction): boolean {
  const currentName = account.value?.commander_display_name;
  if (currentName !== null && currentName !== undefined && currentName.trim() !== '') {
    return false;
  }

  pendingCrashAction.value = action;
  error.value = '';
  void openSettings();
  return true;
}

async function resumePendingCrashAction(): Promise<void> {
  const action = pendingCrashAction.value;
  if (action === null || account.value?.commander_display_name === null) {
    return;
  }

  pendingCrashAction.value = null;
  activeView.value = 'crashes';
  error.value = '';
  if (action.type === 'create') {
    activeCrashPage.value = 'create';
  } else if (action.type === 'public-join') {
    activeCrashPage.value = 'discover';
    await submitJoin(action.crashId, { method: 'public' });
  } else {
    activeCrashPage.value = 'discover';
    joinCrashId.value = String(action.crashId);
    joinToken.value = action.token;
    await submitJoin(action.crashId, {
      method: 'token',
      token: action.token,
    });
  }
}

async function toggleSystem(system: SystemSummary): Promise<void> {
  if (openSystem.value === system) {
    closeHierarchy();
    return;
  }
  openSystem.value = system;
  closeBodies();
  await loadBodyPage();
}

async function toggleBody(body: BodySummary): Promise<void> {
  if (openBody.value === body) {
    openBody.value = null;
    closeLocations();
    return;
  }
  openBody.value = body;
  closeLocations();
  await loadLocationPage();
}

async function toggleLocation(location: LocationSummary): Promise<void> {
  if (openLocation.value === location) {
    ++bookmarkRequestId;
    openLocation.value = null;
    bookmarks.value = [];
    return;
  }
  openLocation.value = location;
  bookmarks.value = [];
  await loadBookmarkPage();
}

function openBookmarkShare(
  label: string,
  rule: ShareRuleTarget,
  scope: BookmarkShareTarget['scope'],
): void {
  bookmarkShareTarget.value = { label, rule, scope };
  selectedShareCrashIds.value = crashes.value
    .filter(crash => bookmarkCrashIsShared(crash.id, scope))
    .map(crash => crash.id);
  bookmarkShareNotice.value = '';
  error.value = '';
}

function closeBookmarkShare(): void {
  bookmarkShareTarget.value = null;
  selectedShareCrashIds.value = [];
}

function ruleCoversScope(
  rule: ShareIncludeRule,
  scope: BookmarkShareTarget['scope'],
): boolean {
  if (rule.target_type === 'system') {
    return rule.system_address !== null
      ? rule.system_address === scope.system_address
      : rule.system_name === scope.system_name;
  }
  if (rule.target_type === 'body') {
    return rule.body_record_id === scope.body_record_id;
  }
  if (rule.target_type === 'location') {
    return rule.body_record_id === scope.body_record_id
      && rule.location_key === scope.location_key;
  }

  return rule.source_deposit_id === scope.source_deposit_id;
}

function coveringBookmarkRules(
  crashId: number,
  scope: BookmarkShareTarget['scope'],
): ShareIncludeRule[] {
  return (bookmarkShareRules.value[crashId] ?? []).filter(
    rule => ruleCoversScope(rule, scope),
  );
}

function bookmarkCrashIsShared(
  crashId: number,
  scope: BookmarkShareTarget['scope'],
): boolean {
  return bookmarkEverythingCrashIds.value.includes(crashId)
    || coveringBookmarkRules(crashId, scope).length > 0;
}

function bookmarkHasShareRule(scope: BookmarkShareTarget['scope']): boolean {
  return crashes.value.some(crash =>
    bookmarkCrashIsShared(crash.id, scope)
  );
}

async function loadBookmarkShareRules(): Promise<void> {
  loadingBookmarkShareRules.value = true;
  try {
    const entries = await Promise.all(crashes.value.map(async crash => {
      const [rulesResult, settings] = await Promise.all([
        fetchJson<CursorCollection<ShareIncludeRule>>(
        `/api/v1/crashes/${crash.id}/sharing/include-rules`,
        ),
        fetchJson<{ data: CrashSharing }>(
          `/api/v1/crashes/${crash.id}/sharing`,
        ),
      ]);

      return [
        crash.id,
        rulesResult.data,
        settings.data.share_everything,
      ] as const;
    }));
    bookmarkShareRules.value = Object.fromEntries(
      entries.map(([id, rules]) => [id, rules]),
    );
    bookmarkEverythingCrashIds.value = entries
      .filter(([, , everything]) => everything)
      .map(([id]) => id);
  } catch (cause) {
    reportError(cause);
  } finally {
    loadingBookmarkShareRules.value = false;
  }
}

async function updateBookmarkSharing(): Promise<void> {
  const target = bookmarkShareTarget.value;
  if (target === null) {
    return;
  }

  savingBookmarkShare.value = true;
  error.value = '';
  bookmarkShareNotice.value = '';
  let addedCount = 0;
  let removedCount = 0;
  try {
    for (const crash of crashes.value) {
      const existing = coveringBookmarkRules(crash.id, target.scope);
      const selected = selectedShareCrashIds.value.includes(crash.id);
      const sharesEverything = bookmarkEverythingCrashIds.value.includes(
        crash.id,
      );
      if (!selected && existing.length === 0 && !sharesEverything) {
        continue;
      }
      if (selected && existing.length === 0 && !sharesEverything) {
        const response = await fetch(
          `/api/v1/crashes/${crash.id}/sharing/include-rules`,
          {
            method: 'POST',
            headers: {
              Accept: 'application/json',
              'Content-Type': 'application/json',
              'X-CSRF-Token': csrfToken(),
            },
            body: JSON.stringify(target.rule),
          },
        );
        if (!response.ok) {
          throw await responseProblem(response);
        }
        addedCount++;
      } else if (!selected) {
        for (const rule of existing) {
          const response = await fetch(
            `/api/v1/crashes/${crash.id}/sharing/include-rules/${rule.id}`,
            {
              method: 'DELETE',
              headers: { 'X-CSRF-Token': csrfToken() },
            },
          );
          if (!response.ok) {
            throw await responseProblem(response);
          }
          removedCount++;
        }
        if (sharesEverything) {
          const response = await fetch(
            `/api/v1/crashes/${crash.id}/sharing`,
            {
              method: 'PUT',
              headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken(),
              },
              body: JSON.stringify({ share_everything: false }),
            },
          );
          if (!response.ok) {
            throw await responseProblem(response);
          }
          removedCount++;
        }
      }
    }
    await loadBookmarkShareRules();
    bookmarkShareNotice.value = addedCount === 0 && removedCount === 0
      ? 'No sharing changes were needed.'
      : 'Sharing rules updated.';
    closeBookmarkShare();
  } catch (cause) {
    reportError(cause);
  } finally {
    savingBookmarkShare.value = false;
  }
}

function shareSystem(system: SystemSummary): void {
  const rule = systemShareRule(system);
  openBookmarkShare(
    system.system_name,
    rule,
    {
      system_address: system.system_address,
      system_name: system.system_name,
      body_record_id: null,
      location_key: null,
      source_deposit_id: null,
    },
  );
}

function systemShareRule(system: SystemSummary): ShareRuleTarget {
  return system.system_address === null
    ? { target_type: 'system', system_name: system.system_name }
    : {
        target_type: 'system',
        system_address: system.system_address,
      };
}

function systemShareScope(
  system: SystemSummary,
): BookmarkShareTarget['scope'] {
  return {
    system_address: system.system_address,
    system_name: system.system_name,
    body_record_id: null,
    location_key: null,
    source_deposit_id: null,
  };
}

function bodyShareScope(body: BodySummary): BookmarkShareTarget['scope'] {
  return {
    system_address: openSystem.value?.system_address ?? null,
    system_name: openSystem.value?.system_name ?? '',
    body_record_id: body.body_record_id,
    location_key: null,
    source_deposit_id: null,
  };
}

function bookmarkShareScope(
  bookmark: Bookmark,
): BookmarkShareTarget['scope'] {
  return {
    system_address: bookmark.system_address,
    system_name: bookmark.system_name,
    body_record_id: bookmark.body_record_id,
    location_key: bookmark.location_key,
    source_deposit_id: bookmark.id,
  };
}

function locationHasShareRule(location: LocationSummary): boolean {
  const scope = locationShareScope(location);

  return scope !== null && bookmarkHasShareRule(scope);
}

function locationShareScope(
  location: LocationSummary,
): BookmarkShareTarget['scope'] | null {
  if (openSystem.value === null || openBody.value === null) {
    return null;
  }

  return {
    system_address: openSystem.value.system_address,
    system_name: openSystem.value.system_name,
    body_record_id: openBody.value.body_record_id,
    location_key: location.location_key,
    source_deposit_id: null,
  };
}

function shareBody(body: BodySummary): void {
  if (openSystem.value === null) {
    return;
  }
  openBookmarkShare(body.body_name, {
    target_type: 'body',
    body_record_id: body.body_record_id,
  }, {
    system_address: openSystem.value.system_address,
    system_name: openSystem.value.system_name,
    body_record_id: body.body_record_id,
    location_key: null,
    source_deposit_id: null,
  });
}

function shareLocation(location: LocationSummary): void {
  if (openSystem.value === null || openBody.value === null) {
    return;
  }
  openBookmarkShare(
    `${openBody.value.body_name}, ${formatLocation(location.location_key)}`,
    {
      target_type: 'location',
      body_record_id: openBody.value.body_record_id,
      location_key: location.location_key,
    },
    {
      system_address: openSystem.value.system_address,
      system_name: openSystem.value.system_name,
      body_record_id: openBody.value.body_record_id,
      location_key: location.location_key,
      source_deposit_id: null,
    },
  );
}

function shareBookmark(bookmark: Bookmark): void {
  openBookmarkShare(bookmark.material || 'Bookmark', {
    target_type: 'source',
    source_deposit_id: bookmark.id,
  }, {
    system_address: bookmark.system_address,
    system_name: bookmark.system_name,
    body_record_id: bookmark.body_record_id,
    location_key: bookmark.location_key,
    source_deposit_id: bookmark.id,
  });
}

function nextPage(
  page: { value: number },
  history: { value: Array<string | null> },
  cursor: { value: string | null },
  loader: () => Promise<void>,
): void {
  if (cursor.value === null) {
    return;
  }
  if (history.value.length === page.value + 1) {
    history.value.push(cursor.value);
  }
  page.value++;
  void loader();
}

function previousPage(
  page: { value: number },
  loader: () => Promise<void>,
): void {
  if (page.value === 0) {
    return;
  }
  page.value--;
  void loader();
}

function nextSystemPage(): void {
  closeHierarchy();
  nextPage(systemPage, systemCursorHistory, systemNextCursor, loadSystemPage);
}

function previousSystemPage(): void {
  closeHierarchy();
  previousPage(systemPage, loadSystemPage);
}

async function removeBookmark(bookmark: Bookmark): Promise<void> {
  if (
    !window.confirm(
      `Remove the ${bookmark.material ?? 'bookmark'} from your personal collection? `
      + 'Existing crash copies will remain.',
    )
  ) {
    return;
  }

  removingId.value = bookmark.id;
  error.value = '';
  try {
    const response = await fetch(`/api/v1/bookmarks/${bookmark.id}`, {
      method: 'DELETE',
      headers: {
        'X-CSRF-Token': csrfToken(),
      },
    });
    if (!response.ok) {
      const problem = (await response.json().catch(() => null)) as ProblemResponse | null;
      throw new Error(
        problem?.detail ?? `The server returned status ${response.status}.`,
      );
    }

    await loadBookmarkPage();
    await Promise.all([
      loadLocationPage(),
      loadBodyPage(),
      loadSystemPage(),
      loadFacets(),
    ]);
  } catch (cause) {
    reportError(cause);
  } finally {
    removingId.value = null;
  }
}

function scheduleRefresh(): void {
  if (authenticated.value !== true) {
    return;
  }
  clearTimeout(refreshTimer);
  refreshTimer = setTimeout(() => {
    if (activeView.value === 'search') {
      const query: Record<string, string> = {};
      if (systemQuery.value !== '') {
        query.system = systemQuery.value;
      }
      if (filters.value.collection !== 'all') {
        query.collection = filters.value.collection;
      }
      if (filters.value.commodity !== '') {
        query.commodity = filters.value.commodity;
      }
      if (filters.value.density !== '') {
        query.density = filters.value.density;
      }
      if (filters.value.amount !== '') {
        query.amount = filters.value.amount;
      }
      if (filters.value.rigs !== '') {
        query.rigs = filters.value.rigs;
      }
      void router.replace({ path: '/bookmarks', query });
    }
    closeHierarchy();
    systemCursorHistory.value = [null];
    systemPage.value = 0;
    systemNextCursor.value = null;
    void Promise.all([loadSystemPage(), loadFacets()]);
  }, 250);
}

function formatDate(value: string): string {
  const date = new Date(value);
  const pad = (part: number): string => String(part).padStart(2, '0');

  return [
    date.getFullYear(),
    pad(date.getMonth() + 1),
    pad(date.getDate()),
  ].join('-') + ' ' + [
    pad(date.getHours()),
    pad(date.getMinutes()),
    pad(date.getSeconds()),
  ].join(':');
}

function formatLocation(location: number): string {
  return location === 0 ? 'Unassigned' : `Location ${location}`;
}

function systemKey(system: SystemSummary): string {
  return system.system_address === null
    ? `name:${system.system_name}`
    : `address:${system.system_address}`;
}

function rigAvailable(rigs: number): boolean {
  return facets.value.rigs.some(value => value >= rigs);
}

function pageLabel(page: number, totalCount: number): string {
  return `Page ${page + 1} of ${Math.max(1, Math.ceil(totalCount / pageSize))}`;
}

function routeString(name: string): string {
  const value = route.query[name];
  return typeof value === 'string' ? value : '';
}

onMounted(async () => {
  if (route.path === '/bookmarks') {
    systemQuery.value = routeString('system');
    filters.value.collection = routeString('collection') || 'all';
    filters.value.commodity = routeString('commodity');
    filters.value.density = routeString('density');
    filters.value.amount = routeString('amount');
    filters.value.rigs = routeString('rigs');
  }
  const initialParams = new URLSearchParams(window.location.search);
  const initialCrashId = initialParams.get('crash');
  const initialToken = initialParams.get('token');
  if (initialCrashId !== null && initialToken !== null) {
    sessionStorage.setItem(
      'CrashCollective.pendingJoin',
      JSON.stringify({ crash: initialCrashId, token: initialToken }),
    );
  }
  await loadSession();
  if (authenticated.value === true) {
    const pendingJoin = sessionStorage.getItem(
      'CrashCollective.pendingJoin',
    );
    let directJoin: { crash?: unknown; token?: unknown } | null = null;
    if (pendingJoin !== null) {
      try {
        directJoin = JSON.parse(pendingJoin) as {
          crash?: unknown;
          token?: unknown;
        };
      } catch (cause) {
        sessionStorage.removeItem('CrashCollective.pendingJoin');
        reportError(cause);
      }
    }
    if (
      typeof directJoin?.crash === 'string'
      && typeof directJoin?.token === 'string'
    ) {
      activeView.value = 'crashes';
      activeCrashPage.value = 'discover';
      joinCrashId.value = directJoin.crash;
      joinToken.value = directJoin.token;
      await Promise.all([loadCrashes(), loadAccountJoinRequests()]);
    } else if (activeView.value === 'search') {
      await loadCrashes();
      await Promise.all([
        loadBookmarkShareRules(),
        loadSystemPage(),
        loadFacets(),
      ]);
    } else if (activeView.value === 'crashes') {
      await Promise.all([loadCrashes(), loadAccountJoinRequests()]);
      const page = routeString('view');
      const crashId = Number(routeString('id'));
      if (page === 'create') {
        activeCrashPage.value = 'create';
      } else if (page === 'discover') {
        activeCrashPage.value = 'discover';
        await loadPublicCrashes();
      } else if (page === 'requests') {
        activeCrashPage.value = 'requests';
      } else if (Number.isInteger(crashId) && crashId > 0) {
        const crash = crashes.value.find(value => value.id === crashId);
        if (crash !== undefined) {
          await selectCrash(crash);
          if (
            page === 'members'
            || page === 'sharing'
            || page === 'access'
          ) {
            activeCrashPage.value = page;
          }
        }
      }
    } else if (activeView.value === 'settings') {
      await loadPluginAccessKey();
    } else {
      await loadOverview();
    }
  } else {
    loadingSystems.value = false;
  }
});
watch(activeView, async view => {
  const path = view === 'search'
    ? '/bookmarks'
    : view === 'crashes'
      ? '/crashes'
      : view === 'settings'
        ? '/account'
        : '/';
  if (route.path !== path) {
    await router.push(path);
  }
  await nextTick();
  pageHeading.value?.focus();
});
watch(
  () => route.path,
  path => {
    activeView.value = path === '/bookmarks'
      ? 'search'
      : path === '/crashes'
        ? 'crashes'
        : path === '/account'
          ? 'settings'
          : 'overview';
  },
  { immediate: true },
);
watch(
  [activeCrashPage, () => selectedCrash.value?.id],
  async ([page, crashId]) => {
    if (activeView.value !== 'crashes') {
      return;
    }
    const query: Record<string, string> = {};
    if (
      crashId !== undefined
      && ['details', 'members', 'sharing', 'access'].includes(page)
    ) {
      query.id = String(crashId);
      if (page !== 'details') {
        query.view = page;
      }
    } else if (page !== 'list') {
      query.view = page;
    }
    await router.replace({ path: '/crashes', query });
  },
);
watch(
  [() => route.query.view, () => route.query.id],
  async ([view, id]) => {
    if (activeView.value !== 'crashes' || authenticated.value !== true) {
      return;
    }
    if (view === 'create') {
      activeCrashPage.value = 'create';
    } else if (view === 'discover') {
      activeCrashPage.value = 'discover';
      await loadPublicCrashes();
    } else if (view === 'requests') {
      activeCrashPage.value = 'requests';
      await loadAccountJoinRequests();
    } else if (typeof id === 'string') {
      const crash = crashes.value.find(value => String(value.id) === id);
      if (crash !== undefined && selectedCrash.value?.id !== crash.id) {
        await selectCrash(crash);
      }
      if (
        view === 'members'
        || view === 'sharing'
        || view === 'access'
      ) {
        activeCrashPage.value = view;
      }
    } else if (activeCrashPage.value !== 'list') {
      activeCrashPage.value = 'list';
      selectedCrash.value = null;
    }
  },
);
watch([systemQuery, filters], scheduleRefresh, { deep: true });
onUnmounted(() => clearTimeout(refreshTimer));
</script>

<template>
  <main class="shell">
    <section v-if="authenticated === null" class="panel access-panel">
      <p class="eyebrow">CrashCollective</p>
      <h1>Checking session...</h1>
    </section>

    <section v-else-if="authenticated === false" class="panel access-panel">
      <p class="eyebrow">Elite Dangerous RhinoSpotter bookmark synchronization</p>
      <h1>CrashCollective</h1>
      <p class="intro">
        Sign in with your Frontier account to browse and manage your synchronized
        bookmarks.
      </p>
      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <a class="primary" href="/auth/frontier">Sign in with Frontier</a>
    </section>

    <section v-else class="app-shell">
      <aside class="side-nav" aria-label="Primary navigation">
        <div class="brand">
          <span class="brand-mark" aria-hidden="true">CC</span>
          <div>
            <strong>CrashCollective</strong>
            <span>v{{ appVersion }}</span>
          </div>
        </div>
        <nav class="primary-nav">
          <button
            type="button"
            class="nav-item"
            :class="{ active: activeView === 'overview' }"
            @click="openOverview"
          >
            Overview
          </button>
          <button
            type="button"
            class="nav-item"
            :class="{ active: activeView === 'search' }"
            @click="openSearch"
          >
            Bookmarks
          </button>
          <button
            type="button"
            class="nav-item"
            :class="{ active: activeView === 'crashes' }"
            @click="openCrashes"
          >
            Crashes
          </button>
          <button
            type="button"
            class="nav-item"
            :class="{ active: activeView === 'settings' }"
            @click="openSettings"
          >
            Account
          </button>
        </nav>
        <div class="nav-account">
          <span class="account-name">
            {{ account?.commander_display_name || 'Commander name not set' }}
          </span>
          <button
            type="button"
            class="nav-sign-out"
            :disabled="signingOut"
            @click="signOut"
          >
            {{ signingOut ? 'Signing out...' : 'Sign out' }}
          </button>
        </div>
      </aside>

      <div class="workspace panel">
        <header class="page-header">
          <div>
            <h1 ref="pageHeading" tabindex="-1">
              {{
                activeView === 'search'
                  ? 'Bookmarks'
                  : activeView === 'crashes'
                    ? 'Crashes'
                    : activeView === 'settings'
                      ? 'Account'
                      : 'Overview'
              }}
            </h1>
            <p class="intro">
              {{
                activeView === 'search'
                  ? 'Browse synchronized bookmarks by system, body, and location.'
                  : activeView === 'crashes'
                    ? 'Create, discover, and join crashes, then manage membership.'
                  : activeView === 'settings'
                    ? 'Manage account preferences and RhinoSpotter access.'
                    : 'Review synchronization status.'
              }}
            </p>
          </div>
          <button
            v-if="activeView === 'search'"
            type="button"
            class="secondary"
            :disabled="loadingSystems"
            @click="loadSystemPage"
          >
            {{ loadingSystems ? 'Loading...' : 'Reload' }}
          </button>
          <button
            type="button"
            class="secondary mobile-sign-out"
            :disabled="signingOut"
            @click="signOut"
          >
            {{ signingOut ? 'Signing out...' : 'Sign out' }}
          </button>
        </header>

        <div v-if="error" class="error-banner" role="alert">
          {{ error }}
        </div>

      <div v-if="activeView === 'crashes'" class="crash-manager">
        <section
          v-if="activeCrashPage === 'create'"
          class="settings-card"
          aria-labelledby="create-crash-heading"
        >
          <div class="settings-heading">
            <div>
              <p class="section-kicker">New crash</p>
              <h2 id="create-crash-heading">Create a crash</h2>
            </div>
            <button type="button" class="secondary" @click="openCrashList">
              Back to crashes
            </button>
          </div>
          <p>
            You become the owner. Join methods start disabled until you enable
            them in crash details.
          </p>
          <form class="crash-form" @submit.prevent="createCrash">
            <label>
              Name
              <input
                v-model="crashName"
                type="text"
                minlength="1"
                maxlength="255"
                required
                autocomplete="off"
              >
            </label>
            <label>
              Description
              <textarea
                v-model="crashDescription"
                maxlength="2000"
                rows="3"
              ></textarea>
            </label>
            <div class="settings-actions">
              <button type="submit" :disabled="creatingCrash || crashName.trim() === ''">
                {{ creatingCrash ? 'Creating...' : 'Create crash' }}
              </button>
            </div>
          </form>
        </section>

        <template v-else-if="activeCrashPage === 'list'">
          <div class="results-heading crash-list-heading">
            <div>
              <p class="section-kicker">Memberships</p>
              <h2>Your crashes</h2>
            </div>
            <div class="settings-actions">
              <button
                type="button"
                class="secondary"
                :disabled="loadingCrashes"
                @click="loadCrashes"
              >
                Reload
              </button>
              <button type="button" @click="openCreateCrash">
                Create crash
              </button>
              <button type="button" class="secondary" @click="openCrashDiscovery">
                Discover and join
              </button>
              <button
                type="button"
                class="secondary"
                @click="openAccountJoinRequests"
              >
                My join requests
              </button>
            </div>
          </div>

          <p v-if="loadingCrashes" class="muted">Loading crashes...</p>
          <p v-else-if="crashes.length === 0" class="muted">
            You do not belong to a crash yet.
          </p>
          <div v-else class="crash-list">
            <button
              v-for="crash in crashes"
              :key="crash.id"
              type="button"
              class="crash-choice"
              @click="selectCrash(crash)"
            >
              <span class="crash-choice-name">{{ crash.name }}</span>
              <span class="role-badge">{{ crash.role }}</span>
              <span v-if="crash.description" class="crash-choice-description">
                {{ crash.description }}
              </span>
            </button>
          </div>
        </template>

        <section
          v-else-if="activeCrashPage === 'discover'"
          class="settings-card"
          aria-labelledby="discover-crashes-heading"
        >
          <div class="settings-heading">
            <div>
              <p class="section-kicker">Public discovery</p>
              <h2 id="discover-crashes-heading">Discover and join a crash</h2>
            </div>
            <button type="button" class="secondary" @click="openCrashList">
              Back to your crashes
            </button>
          </div>

          <form class="crash-search" @submit.prevent="searchPublicCrashes">
            <label>
              Search public crashes
              <input
                v-model="publicCrashQuery"
                type="search"
                maxlength="100"
                placeholder="Crash name"
              >
            </label>
            <button type="submit" :disabled="loadingPublicCrashes">
              {{ loadingPublicCrashes ? 'Searching...' : 'Search' }}
            </button>
          </form>

          <p v-if="loadingPublicCrashes" class="muted">Loading crashes...</p>
          <p v-else-if="publicCrashes.length === 0" class="muted">
            No public crashes match this search.
          </p>
          <div v-else class="crash-discovery-list">
            <article v-for="crash in publicCrashes" :key="crash.id">
              <div>
                <h3>{{ crash.name }}</h3>
                <p v-if="crash.description">{{ crash.description }}</p>
                <p v-else class="muted">No description.</p>
              </div>
              <button
                type="button"
                :disabled="joiningCrashId !== null"
                @click="submitPublicJoin(crash)"
              >
                {{ joiningCrashId === crash.id ? 'Joining...' : 'Request to join' }}
              </button>
            </article>
          </div>
          <div class="pagination">
            <button
              type="button"
              class="secondary"
              :disabled="loadingPublicCrashes || publicCrashPage === 0"
              aria-label="Previous page"
              @click="previousPublicCrashPage"
            >
              ‹
            </button>
            <span>{{ pageLabel(publicCrashPage, publicCrashTotalCount) }}</span>
            <button
              type="button"
              class="secondary"
              :disabled="loadingPublicCrashes || publicCrashCursor === null"
              aria-label="Next page"
              @click="nextPublicCrashPage"
            >
              ›
            </button>
          </div>

          <div class="join-divider"></div>
          <h3>Join with a link or code</h3>
          <p>
            Enter the crash ID and secret from a shared CrashCollective join
            link or code. A direct link fills these fields for you.
          </p>
          <form class="crash-form join-token-form" @submit.prevent="submitTokenJoin">
            <label>
              Crash ID
              <input
                v-model="joinCrashId"
                type="number"
                min="1"
                inputmode="numeric"
                required
              >
            </label>
            <label>
              Join link or code
              <input
                v-model="joinToken"
                type="text"
                maxlength="255"
                required
                autocomplete="off"
              >
            </label>
            <div class="settings-actions">
              <button type="submit" :disabled="joiningCrashId !== null">
                Join with code
              </button>
            </div>
          </form>
        </section>

        <section
          v-else-if="activeCrashPage === 'requests'"
          class="settings-card"
          aria-labelledby="account-join-requests-heading"
        >
          <div class="settings-heading">
            <div>
              <p class="section-kicker">Membership</p>
              <h2 id="account-join-requests-heading">My join requests</h2>
            </div>
            <button type="button" class="secondary" @click="openCrashList">
              Back to your crashes
            </button>
          </div>
          <p v-if="loadingAccountJoinRequests" class="muted">
            Loading join requests...
          </p>
          <p v-else-if="accountJoinRequests.length === 0" class="muted">
            You have not requested to join another crash.
          </p>
          <div v-else class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Crash</th>
                  <th>Method</th>
                  <th>Status</th>
                  <th>Requested</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="request in accountJoinRequests" :key="request.id">
                  <td>{{ request.crash_id }}</td>
                  <td>{{ request.method }}</td>
                  <td><span class="role-badge">{{ request.status }}</span></td>
                  <td>{{ formatDate(request.requested_at) }}</td>
                </tr>
              </tbody>
            </table>
          </div>

        </section>

        <section
          v-if="
            activeCrashPage === 'access'
            && selectedCrash
            && canManageCrash()
          "
          class="settings-card"
          aria-label="Crash join management"
        >
          <template v-if="canManageCrash()">
            <div class="settings-heading">
              <div>
                <p class="section-kicker">{{ selectedCrash?.name }}</p>
                <h2>Join access</h2>
              </div>
              <button
                type="button"
                class="secondary"
                @click="selectedCrash && selectCrash(selectedCrash)"
              >
                Back to crash
              </button>
            </div>
            <section aria-labelledby="join-settings-heading">
              <div class="settings-heading">
                <div>
                  <p class="section-kicker">Membership controls</p>
                  <h3 id="join-settings-heading">Join settings</h3>
                </div>
                <span
                  v-if="selectedJoinSettings?.public_join_enabled"
                  class="key-status"
                >
                  Public
                </span>
              </div>
              <p v-if="loadingJoinSettings" class="muted">
                Loading join settings...
              </p>
              <form
                v-else-if="selectedJoinSettings"
                class="join-settings-form"
                @submit.prevent="saveCrashJoinSettings"
              >
                <label class="checkbox-label">
                  <input
                    v-model="selectedJoinSettings.link_enabled"
                    type="checkbox"
                  >
                  Enable join links and codes
                </label>
                <label class="checkbox-label">
                  <input
                    v-model="selectedJoinSettings.link_requires_approval"
                    type="checkbox"
                    :disabled="!selectedJoinSettings.link_enabled"
                  >
                  Links and codes require moderator approval
                </label>
                <label class="checkbox-label">
                  <input
                    v-model="selectedJoinSettings.public_join_enabled"
                    type="checkbox"
                  >
                  Show this crash in public discovery
                </label>
                <label class="checkbox-label">
                  <input
                    v-model="
                      selectedJoinSettings.public_join_requires_approval
                    "
                    type="checkbox"
                    :disabled="!selectedJoinSettings.public_join_enabled"
                  >
                  Public joins require moderator approval
                </label>
                <div class="settings-actions">
                  <button type="submit" :disabled="savingJoinSettings">
                    {{
                      savingJoinSettings ? 'Saving...' : 'Save join settings'
                    }}
                  </button>
                </div>
              </form>
            </section>

            <div class="join-divider"></div>
            <section aria-labelledby="join-tokens-heading">
              <div class="settings-heading">
                <div>
                  <p class="section-kicker">Direct access</p>
                  <h3 id="join-tokens-heading">Join links and codes</h3>
                </div>
              </div>
              <p>
                A token is shown only after creation. Disable links and codes
                to stop future use, or revoke an individual token below.
              </p>

              <form
                class="join-token-creator"
                @submit.prevent="createCrashJoinToken"
              >
                <label>
                  Token format
                  <select v-model="joinTokenType">
                    <option value="link">Link</option>
                    <option value="code">Code</option>
                  </select>
                </label>
                <label>
                  Use policy
                  <select v-model="joinTokenPolicy">
                    <option value="one-use">One use</option>
                    <option value="time-limited">Time limited</option>
                    <option value="permanent">Permanent</option>
                  </select>
                </label>
                <label v-if="joinTokenPolicy === 'time-limited'">
                  Expiry date
                  <input
                    :value="joinTokenExpiryDate"
                    type="date"
                    required
                    @change="selectJoinTokenExpiryDate"
                  >
                </label>
                <label v-if="joinTokenPolicy === 'time-limited'">
                  Expiry time
                  <input
                    v-model="joinTokenExpiryTime"
                    type="text"
                    inputmode="numeric"
                    placeholder="HH:mm:ss"
                    pattern="([01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]"
                    required
                  >
                </label>
                <div class="settings-actions">
                  <button
                    type="submit"
                    :disabled="
                      creatingJoinToken
                      || !selectedJoinSettings?.link_enabled
                    "
                  >
                    {{ creatingJoinToken ? 'Creating...' : 'Create token' }}
                  </button>
                </div>
              </form>
              <p
                v-if="!selectedJoinSettings?.link_enabled"
                class="muted"
              >
                Enable join links and codes before creating a token.
              </p>

              <div v-if="createdJoinToken" class="created-token">
                <p>
                  Save this secret now. It will not be shown when the page is
                  reloaded.
                </p>
                <div class="key-value">
                  <code>{{ createdJoinToken.token }}</code>
                </div>
                <div class="settings-actions wrap">
                  <button
                    type="button"
                    class="secondary"
                    @click="copyCreatedJoinToken"
                  >
                    Copy secret
                  </button>
                  <button
                    v-if="createdJoinToken.token_type === 'link'"
                    type="button"
                    class="secondary"
                    @click="copyDirectJoinUrl"
                  >
                    Copy direct link
                  </button>
                </div>
              </div>

              <p v-if="loadingJoinTokens" class="muted">Loading tokens...</p>
              <p v-else-if="crashJoinTokens.length === 0" class="muted">
                No active join tokens.
              </p>
              <div v-else class="table-wrap">
                <table>
                  <thead>
                    <tr>
                      <th>Type</th>
                      <th>Policy</th>
                      <th>Expires</th>
                      <th>Created</th>
                      <th></th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="token in crashJoinTokens" :key="token.id">
                      <td>{{ token.token_type }}</td>
                      <td>{{ token.use_policy }}</td>
                      <td>
                        {{
                          token.expires_at
                            ? formatDate(token.expires_at)
                            : 'Never'
                        }}
                      </td>
                      <td>{{ formatDate(token.created_at) }}</td>
                      <td>
                        <button
                          type="button"
                          class="remove"
                          :disabled="revokingJoinTokenId !== null"
                          @click="revokeCrashJoinToken(token)"
                        >
                          {{
                            revokingJoinTokenId === token.id
                              ? 'Revoking...'
                              : 'Revoke'
                          }}
                        </button>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </section>

            <div class="join-divider"></div>
            <section aria-labelledby="join-requests-heading">
              <div class="settings-heading">
                <div>
                  <p class="section-kicker">Moderation</p>
                  <h3 id="join-requests-heading">Join requests</h3>
                </div>
                <button
                  type="button"
                  class="secondary"
                  :disabled="loadingCrashJoinRequests"
                  @click="loadCrashJoinRequests(selectedCrash)"
                >
                  Reload
                </button>
              </div>
              <p v-if="loadingCrashJoinRequests" class="muted">
                Loading join requests...
              </p>
              <p v-else-if="crashJoinRequests.length === 0" class="muted">
                No join requests.
              </p>
              <div v-else class="table-wrap">
                <table>
                  <thead>
                    <tr>
                      <th>Account</th>
                      <th>Method</th>
                      <th>Status</th>
                      <th>Requested</th>
                      <th></th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="request in crashJoinRequests" :key="request.id">
                      <td>{{ request.account_id }}</td>
                      <td>{{ request.method }}</td>
                      <td><span class="role-badge">{{ request.status }}</span></td>
                      <td>{{ formatDate(request.requested_at) }}</td>
                      <td>
                        <div
                          v-if="request.status === 'pending'"
                          class="request-actions"
                        >
                          <button
                            type="button"
                            :disabled="decidingJoinRequestId !== null"
                            @click="
                              decideCrashJoinRequest(request, 'approved')
                            "
                          >
                            Approve
                          </button>
                          <button
                            type="button"
                            class="remove"
                            :disabled="decidingJoinRequestId !== null"
                            @click="
                              decideCrashJoinRequest(request, 'rejected')
                            "
                          >
                            Reject
                          </button>
                        </div>
                        <span v-else>
                          {{ request.status }}
                        </span>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </section>
          </template>
        </section>

        <section
          v-if="activeCrashPage === 'details' && selectedCrash"
          class="settings-card crash-overview"
          aria-labelledby="crash-overview-heading"
        >
          <div class="settings-heading">
            <div>
              <p class="section-kicker">{{ selectedCrash.role }}</p>
              <h2 id="crash-overview-heading">{{ selectedCrash.name }}</h2>
            </div>
            <button type="button" class="secondary" @click="openCrashList">
              Back to crashes
            </button>
          </div>
          <p v-if="selectedCrash.description">
            {{ selectedCrash.description }}
          </p>
          <div class="summary-grid compact">
            <article class="summary-card">
              <span>Bookmarks</span>
              <strong>{{ selectedCrashBookmarkCount }}</strong>
            </article>
            <article class="summary-card">
              <span>Systems</span>
              <strong>{{ selectedCrashSystemCount }}</strong>
            </article>
            <article class="summary-card">
              <span>Members</span>
              <strong>{{ crashMembers.length }}</strong>
            </article>
            <article class="summary-card">
              <span>Discovery</span>
              <strong class="summary-status">
                {{ selectedCrash.is_public ? 'Public' : 'Private' }}
              </strong>
            </article>
          </div>
          <div class="crash-action-grid">
            <button type="button" @click="openCrashAction('sharing')">
              <strong>Sharing</strong>
              <span>Choose which bookmarks this crash receives.</span>
            </button>
            <button type="button" @click="openCrashAction('members')">
              <strong>Members</strong>
              <span>Review roles and membership.</span>
            </button>
            <button
              v-if="canManageCrash()"
              type="button"
              @click="openCrashAction('access')"
            >
              <strong>Join access</strong>
              <span>Manage discovery, links, and requests.</span>
            </button>
          </div>
        </section>

        <section
          v-if="activeCrashPage === 'members' && selectedCrash"
          class="settings-card crash-details"
          aria-labelledby="crash-members-heading"
        >
          <div class="settings-heading">
            <div>
              <p class="section-kicker">{{ selectedCrash.name }}</p>
              <h2 id="crash-members-heading">Members</h2>
            </div>
            <div class="crash-detail-actions">
              <button
                type="button"
                class="secondary"
                @click="selectCrash(selectedCrash)"
              >
                Back to crash
              </button>
              <button
                v-if="selectedCrash.role !== 'owner'"
                type="button"
                class="remove"
                :disabled="leavingCrash"
                @click="leaveCrash"
              >
                {{ leavingCrash ? 'Leaving...' : 'Leave crash' }}
              </button>
              <button
                v-else-if="crashMembers.length === 1"
                type="button"
                class="remove"
                :disabled="deletingCrash"
                @click="deleteCrash"
              >
                {{ deletingCrash ? 'Deleting...' : 'Delete crash' }}
              </button>
            </div>
          </div>
          <p v-if="loadingCrashMembers" class="muted">Loading members...</p>
          <div v-else class="table-wrap">
            <table>
                <thead>
                  <tr>
                    <th>Account</th>
                    <th>Role</th>
                    <th>Joined</th>
                    <th>Shared</th>
                    <th>Last update</th>
                    <th></th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="membership in crashMembers" :key="membership.account_id">
                    <td>
                      {{ membership.commander_display_name || 'Commander name not set' }}
                    </td>
                    <td>
                      <select
                        v-if="
                          canManageCrash()
                          && membership.role !== 'owner'
                        "
                        :value="membership.role"
                        :disabled="changingMembershipId !== null"
                        aria-label="Membership role"
                        @change="changeMembershipRole(membership, $event)"
                      >
                        <option value="member">Member</option>
                        <option value="moderator">Moderator</option>
                        <option
                          v-if="
                            selectedCrash.role === 'owner'
                            && membership.role === 'moderator'
                          "
                          value="owner"
                        >
                          Owner
                        </option>
                      </select>
                      <span v-else>{{ membership.role }}</span>
                    </td>
                    <td>{{ formatDate(membership.created_at) }}</td>
                    <td>{{ membership.shared_bookmark_count }}</td>
                    <td>
                      {{
                        membership.last_shared_bookmark_updated_at
                          ? formatDate(
                              membership.last_shared_bookmark_updated_at
                            )
                          : 'No update time'
                      }}
                    </td>
                    <td>
                      <button
                        v-if="
                          canManageCrash()
                          && membership.role !== 'owner'
                          && !(
                            selectedCrash.role === 'moderator'
                            && membership.role === 'moderator'
                          )
                          && membership.account_id !== account?.id
                        "
                        type="button"
                        class="remove"
                        :disabled="removingMembershipId !== null"
                        @click="removeCrashMember(membership)"
                      >
                        {{
                          removingMembershipId === membership.account_id
                            ? 'Removing...'
                            : 'Remove'
                        }}
                      </button>
                    </td>
                  </tr>
                </tbody>
            </table>
          </div>
        </section>

        <section
          v-if="activeCrashPage === 'sharing' && selectedCrash"
          class="settings-card crash-details"
          aria-labelledby="crash-sharing-heading"
        >
          <div class="settings-heading">
            <div>
              <p class="section-kicker">{{ selectedCrash.name }}</p>
              <h2 id="crash-sharing-page-heading">Bookmark sharing</h2>
            </div>
            <button
              type="button"
              class="secondary"
              @click="selectCrash(selectedCrash)"
            >
              Back to crash
            </button>
          </div>
          <section aria-labelledby="crash-sharing-heading">
            <div class="settings-heading">
              <div>
                <p class="section-kicker">Your bookmarks</p>
                <h3 id="crash-sharing-heading">Share with this crash</h3>
              </div>
            </div>
            <p>
              Bookmarks stay private until you share everything or add an
              include rule. Turning sharing off retains copies already shared.
              RhinoSpotter controls whether each upload includes the commander
              name or anonymous attribution.
            </p>
            <p v-if="loadingCrashSharing" class="muted">
              Loading sharing settings...
            </p>
            <form
              v-else-if="crashSharing"
              class="join-settings-form"
              @submit.prevent="saveCrashSharing"
            >
              <label class="checkbox-label">
                <input
                  v-model="crashSharing.share_everything"
                  type="checkbox"
                >
                Share all my existing and future bookmarks
              </label>
              <div class="settings-actions">
                <button type="submit" :disabled="savingCrashSharing">
                  {{
                    savingCrashSharing
                      ? 'Saving...'
                      : 'Save sharing settings'
                  }}
                </button>
              </div>
            </form>
          </section>

          <div class="join-divider"></div>
          <section aria-labelledby="crash-include-rules-heading">
            <div class="settings-heading">
              <div>
                <p class="section-kicker">Selected sharing</p>
                <h3 id="crash-include-rules-heading">Include rules</h3>
              </div>
            </div>
            <p>
              Include a system, body, numbered location, or one source
              bookmark. New matching bookmarks are shared automatically.
            </p>
            <form
              class="share-rule-form"
              @submit.prevent="addShareIncludeRule"
            >
              <label>
                Target
                <select v-model="includeTargetType">
                  <option value="source">Source bookmark</option>
                  <option value="system">System</option>
                  <option value="body">Body</option>
                  <option value="location">Numbered location</option>
                </select>
              </label>
              <template v-if="includeTargetType === 'system'">
                <label>
                  System address
                  <input
                    v-model="includeSystemAddress"
                    type="number"
                    min="0"
                    placeholder="Use address or name"
                  >
                </label>
                <label>
                  System name
                  <input
                    v-model="includeSystemName"
                    type="text"
                    maxlength="255"
                    placeholder="Only without an address"
                  >
                </label>
              </template>
              <label
                v-if="
                  includeTargetType === 'body'
                  || includeTargetType === 'location'
                "
              >
                Body record ID
                <input
                  v-model="includeBodyRecordId"
                  type="number"
                  min="1"
                  required
                >
              </label>
              <label v-if="includeTargetType === 'location'">
                Location
                <input
                  v-model="includeLocationKey"
                  type="number"
                  min="1"
                  required
                >
              </label>
              <label v-if="includeTargetType === 'source'">
                Source bookmark ID
                <input
                  v-model="includeSourceDepositId"
                  type="number"
                  min="1"
                  required
                >
              </label>
              <div class="settings-actions">
                <button type="submit" :disabled="addingShareIncludeRule">
                  {{
                    addingShareIncludeRule
                      ? 'Adding...'
                      : 'Add include rule'
                  }}
                </button>
              </div>
            </form>

            <p v-if="loadingShareIncludeRules" class="muted">
              Loading include rules...
            </p>
            <p v-else-if="shareIncludeRules.length === 0" class="muted">
              No include rules.
            </p>
            <div v-else class="rule-list">
              <article v-for="rule in shareIncludeRules" :key="rule.id">
                <span>{{ includeRuleSummary(rule) }}</span>
                <button
                  type="button"
                  class="remove"
                  :disabled="removingShareIncludeRuleId !== null"
                  @click="removeShareIncludeRule(rule)"
                >
                  {{
                    removingShareIncludeRuleId === rule.id
                      ? 'Removing...'
                      : 'Remove'
                  }}
                </button>
              </article>
            </div>
          </section>
        </section>
      </div>

      <div v-else-if="activeView === 'settings'" class="settings">
        <div class="results-heading">
          <div>
            <p class="section-kicker">Account</p>
            <h2>Preferences</h2>
          </div>
          <button type="button" class="secondary" @click="closeSettings">
            Back to overview
          </button>
        </div>

        <form class="settings-card" @submit.prevent="savePreferences">
          <p v-if="pendingCrashAction" class="setup-notice">
            Set your commander display name to continue with the crash action.
          </p>
          <label>
            Commander display name
            <input
              v-model="commanderDisplayName"
              type="text"
              maxlength="255"
              autocomplete="nickname"
              :required="pendingCrashAction !== null || account?.commander_display_name !== null"
            >
          </label>
          <div class="settings-actions">
            <button type="submit" :disabled="savingPreferences">
              {{ savingPreferences ? 'Saving...' : 'Save preferences' }}
            </button>
          </div>
        </form>

        <section class="settings-card" aria-labelledby="plugin-key-heading">
          <div class="settings-heading">
            <div>
              <p class="section-kicker">RhinoSpotter</p>
              <h2 id="plugin-key-heading">Plugin access key</h2>
            </div>
            <span v-if="pluginKey" class="key-status">Active</span>
          </div>

          <p v-if="loadingPluginKey" class="muted">Loading plugin access key...</p>
          <template v-else-if="pluginKey">
            <p>
              Issued {{ formatDate(pluginKey.issued_at) }}. Keep this key private.
              Revoke it before generating a replacement.
            </p>
            <div class="key-value">
              <code>
                {{
                  showPluginKey
                    ? pluginKey.access_key
                    : 'cc_' + '•'.repeat(64)
                }}
              </code>
            </div>
            <div class="settings-actions wrap">
              <button
                type="button"
                class="secondary"
                @click="showPluginKey = !showPluginKey"
              >
                {{ showPluginKey ? 'Hide key' : 'View key' }}
              </button>
              <button
                v-if="showPluginKey"
                type="button"
                class="secondary"
                @click="copyPluginAccessKey"
              >
                Copy key
              </button>
              <button
                type="button"
                class="remove"
                :disabled="changingPluginKey"
                @click="revokePluginAccessKey"
              >
                Revoke key
              </button>
            </div>
          </template>
          <template v-else>
            <p>
              Generate a key to connect RhinoSpotter to your CrashCollective account.
            </p>
            <div class="settings-actions">
              <button
                type="button"
                :disabled="changingPluginKey"
                @click="generatePluginAccessKey"
              >
                {{ changingPluginKey ? 'Generating...' : 'Generate key' }}
              </button>
            </div>
          </template>
        </section>
      </div>

      <div v-else-if="activeView === 'overview'" class="overview">
        <p v-if="loadingOverview" class="muted">Loading overview...</p>
        <template v-else-if="overview">
          <section v-if="overview.plugin_key_active" class="overview-hero">
            <div>
              <p class="section-kicker">Synchronization</p>
              <h2>
                {{
                  overview.latest_received_at
                    ? 'Your bookmarks are synchronized'
                    : 'Start synchronizing bookmarks'
                }}
              </h2>
              <p v-if="overview.latest_received_at" class="overview-copy">
                Latest bookmark received {{ formatDate(overview.latest_received_at) }}.
              </p>
              <p v-else class="overview-copy">
                Configure RhinoSpotter with your plugin access key, then upload
                your first bookmark.
              </p>
            </div>
          </section>

          <section v-else class="attention-card">
            <div>
              <p class="section-kicker">Action needed</p>
              <h2>Connect RhinoSpotter</h2>
              <p>Generate a plugin access key in account settings.</p>
            </div>
            <button type="button" @click="openSettings">
              Open account settings
            </button>
          </section>

          <div class="summary-grid">
            <article class="summary-card">
              <span>Bookmarks</span>
              <strong>{{ overview.bookmark_count }}</strong>
            </article>
            <article class="summary-card">
              <span>Systems</span>
              <strong>{{ overview.system_count }}</strong>
            </article>
            <article class="summary-card">
              <span>Crashes</span>
              <strong>{{ overview.crash_count }}</strong>
            </article>
            <article class="summary-card">
              <span>RhinoSpotter key</span>
              <strong class="summary-status">
                {{ overview.plugin_key_active ? 'Active' : 'Not set' }}
              </strong>
            </article>
          </div>

          <section class="recent-section" aria-labelledby="recent-heading">
            <div class="results-heading">
              <div>
                <p class="section-kicker">Activity</p>
                <h2 id="recent-heading">Recent bookmarks</h2>
              </div>
            </div>
            <p v-if="overview.recent_bookmarks.length === 0" class="muted">
              No bookmarks have been synchronized yet.
            </p>
            <div v-else class="table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>System</th>
                    <th>Body</th>
                    <th>Location</th>
                    <th>Material</th>
                    <th>Density</th>
                    <th>Rigs</th>
                    <th>Received</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="bookmark in overview.recent_bookmarks" :key="bookmark.id">
                    <td>{{ bookmark.system_name }}</td>
                    <td>{{ bookmark.body_name }}</td>
                    <td>
                      {{ formatLocation(bookmark.location_key) }}
                    </td>
                    <td>{{ bookmark.material || 'Unknown' }}</td>
                    <td>{{ bookmark.density || 'Unknown' }}</td>
                    <td>{{ bookmark.rigs ?? 'Unknown' }}</td>
                    <td>{{ formatDate(bookmark.received_at) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </section>
        </template>
      </div>

      <template v-else>
      <form class="filters" @submit.prevent>
        <label>
          Collection
          <select v-model="filters.collection">
            <option value="all">All</option>
            <option value="personal">Personal</option>
            <option
              v-for="crash in crashes"
              :key="crash.id"
              :value="`crash:${crash.id}`"
            >
              {{ crash.name }}
            </option>
          </select>
        </label>
        <label class="system-search">
          System
          <input
            v-model.trim="systemQuery"
            type="search"
            maxlength="255"
            placeholder="Search system names"
          >
        </label>
        <label>
          Commodity
          <select v-model="filters.commodity" :disabled="loadingFacets">
            <option value="">Any</option>
            <option
              v-for="commodity in facets.commodities"
              :key="commodity"
              :value="commodity"
            >
              {{ commodity }}
            </option>
            <option
              v-if="
                filters.commodity !== ''
                && !facets.commodities.includes(filters.commodity)
              "
              :value="filters.commodity"
              disabled
            >
              {{ filters.commodity }}
            </option>
          </select>
        </label>
        <label>
          Density
          <select v-model="filters.density" :disabled="loadingFacets">
            <option value="">Any</option>
            <option
              v-for="density in facets.densities"
              :key="density"
              :value="density"
            >
              {{ density }}
            </option>
            <option
              v-if="
                filters.density !== ''
                && !facets.densities.includes(filters.density)
              "
              :value="filters.density"
              disabled
            >
              {{ filters.density }}
            </option>
          </select>
        </label>
        <label>
          Amount
          <select v-model="filters.amount" :disabled="loadingFacets">
            <option value="">Any</option>
            <option
              v-for="amount in facets.amounts"
              :key="amount"
              :value="amount"
            >
              {{ amount }}
            </option>
            <option
              v-if="filters.amount !== '' && !facets.amounts.includes(filters.amount)"
              :value="filters.amount"
              disabled
            >
              {{ filters.amount }}
            </option>
          </select>
        </label>
        <label>
          Rigs
          <select v-model="filters.rigs" :disabled="loadingFacets">
            <option value="">Any</option>
            <option
              v-for="rigs in 6"
              :key="rigs"
              :value="String(rigs)"
              :disabled="!rigAvailable(rigs)"
            >
              {{ rigs }} or more
            </option>
          </select>
        </label>
        <div class="filter-actions">
          <button type="button" class="secondary" @click="resetFilters">
            Clear filters
          </button>
        </div>
      </form>

      <p v-if="bookmarkShareNotice" class="setup-notice" role="status">
        {{ bookmarkShareNotice }}
      </p>

      <section
        v-if="bookmarkShareTarget"
        class="settings-card bookmark-share-picker"
        aria-labelledby="bookmark-share-heading"
      >
        <div class="settings-heading">
          <div>
            <p class="section-kicker">Share personal bookmarks</p>
            <h2 id="bookmark-share-heading">
              {{ bookmarkShareTarget.label }}
            </h2>
          </div>
          <button
            type="button"
            class="secondary"
            :disabled="savingBookmarkShare"
            @click="closeBookmarkShare"
          >
            Cancel
          </button>
        </div>
        <p v-if="loadingCrashes" class="muted">Loading crashes...</p>
        <p v-else-if="crashes.length === 0" class="muted">
          Join a crash before sharing bookmarks.
        </p>
        <p v-else-if="loadingBookmarkShareRules" class="muted">
          Loading sharing rules...
        </p>
        <form v-else @submit.prevent="updateBookmarkSharing">
          <div class="bookmark-share-crashes">
            <label
              v-for="crash in crashes"
              :key="crash.id"
              class="checkbox-label"
            >
              <input
                v-model="selectedShareCrashIds"
                type="checkbox"
                :value="crash.id"
              >
              {{ crash.name }}
              <span
                v-if="
                  bookmarkEverythingCrashIds.includes(crash.id)
                "
                class="share-rule-status"
              >
                Share everything
              </span>
              <span
                v-else-if="
                  coveringBookmarkRules(
                    crash.id,
                    bookmarkShareTarget.scope,
                  ).length > 0
                "
                class="share-rule-status"
              >
                Shared
              </span>
            </label>
          </div>
          <div class="settings-actions">
            <button
              type="submit"
              :disabled="savingBookmarkShare"
            >
              {{
                savingBookmarkShare
                  ? 'Saving...'
                  : 'Save sharing'
              }}
            </button>
          </div>
        </form>
      </section>

      <section class="results" aria-labelledby="systems-heading">
        <div class="results-heading">
          <div>
            <p class="section-kicker">Results</p>
            <h2 id="systems-heading">Systems</h2>
          </div>
        </div>

        <p v-if="loadingSystems" class="muted">Loading systems...</p>
        <p v-else-if="systems.length === 0" class="muted">
          No systems match the selected filters.
        </p>
        <div v-else class="tree">
          <article
            v-for="system in systems"
            :key="systemKey(system)"
            class="tree-node system-node"
          >
            <div class="tree-node-row">
              <button
                type="button"
                class="tree-trigger"
                :aria-expanded="openSystem === system"
                @click="toggleSystem(system)"
              >
                <span class="chevron" aria-hidden="true">
                  {{ openSystem === system ? '−' : '+' }}
                </span>
                <span class="node-name">{{ system.system_name }}</span>
                <span class="node-count">
                  {{ system.body_count }} {{ system.body_count === 1 ? 'body' : 'bodies' }}
                  · {{ system.bookmark_count }}
                  {{ system.bookmark_count === 1 ? 'bookmark' : 'bookmarks' }}
                </span>
              </button>
              <button
                v-if="filters.collection === 'personal'"
                type="button"
                class="secondary icon-button tree-share-button"
                :class="{ shared: bookmarkHasShareRule(systemShareScope(system)) }"
                :aria-pressed="
                  bookmarkHasShareRule(systemShareScope(system))
                "
                :aria-label="`Share all personal bookmarks in ${system.system_name}`"
                :disabled="loadingBookmarkShareRules"
                :title="
                  bookmarkHasShareRule(systemShareScope(system))
                    ? 'Manage system sharing'
                    : 'Share system'
                "
                @click="shareSystem(system)"
              >
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <circle cx="18" cy="5" r="3"></circle>
                  <circle cx="6" cy="12" r="3"></circle>
                  <circle cx="18" cy="19" r="3"></circle>
                  <path d="m8.7 10.7 6.6-4M8.7 13.3l6.6 4"></path>
                </svg>
              </button>
            </div>

            <div v-if="openSystem === system" class="tree-children">
              <p v-if="loadingBodies" class="muted">Loading bodies...</p>
              <p v-else-if="bodies.length === 0" class="muted">
                No bodies match the selected filters.
              </p>
              <template v-else>
                <article
                  v-for="body in bodies"
                  :key="body.body_record_id"
                  class="tree-node body-node"
                >
                  <div class="tree-node-row">
                    <button
                      type="button"
                      class="tree-trigger"
                      :aria-expanded="openBody === body"
                      @click="toggleBody(body)"
                    >
                      <span class="chevron" aria-hidden="true">
                        {{ openBody === body ? '−' : '+' }}
                      </span>
                      <span class="node-name">{{ body.body_name }}</span>
                      <span class="node-count">
                        {{ body.location_count }}
                        {{ body.location_count === 1 ? 'location' : 'locations' }}
                        · {{ body.bookmark_count }}
                        {{ body.bookmark_count === 1 ? 'bookmark' : 'bookmarks' }}
                      </span>
                    </button>
                    <button
                      v-if="filters.collection === 'personal'"
                      type="button"
                      class="secondary icon-button tree-share-button"
                      :class="{ shared: bookmarkHasShareRule(bodyShareScope(body)) }"
                      :aria-pressed="bookmarkHasShareRule(bodyShareScope(body))"
                      :aria-label="`Share all personal bookmarks on ${body.body_name}`"
                      :disabled="loadingBookmarkShareRules"
                      :title="
                        bookmarkHasShareRule(bodyShareScope(body))
                          ? 'Manage body sharing'
                          : 'Share body'
                      "
                      @click="shareBody(body)"
                    >
                      <svg viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="18" cy="5" r="3"></circle>
                        <circle cx="6" cy="12" r="3"></circle>
                        <circle cx="18" cy="19" r="3"></circle>
                        <path d="m8.7 10.7 6.6-4M8.7 13.3l6.6 4"></path>
                      </svg>
                    </button>
                  </div>

                  <div v-if="openBody === body" class="tree-children">
                    <p v-if="loadingLocations" class="muted">Loading locations...</p>
                    <p v-else-if="locations.length === 0" class="muted">
                      No locations match the selected filters.
                    </p>
                    <template v-else>
                      <article
                        v-for="location in locations"
                        :key="location.location_key"
                        class="tree-node location-node"
                      >
                        <div class="tree-node-row">
                          <button
                            type="button"
                            class="tree-trigger"
                            :aria-expanded="openLocation === location"
                            @click="toggleLocation(location)"
                          >
                            <span class="chevron" aria-hidden="true">
                              {{ openLocation === location ? '−' : '+' }}
                            </span>
                            <span class="node-name">
                              {{ formatLocation(location.location_key) }}
                            </span>
                            <span class="node-count">
                              {{ location.bookmark_count }}
                              {{ location.bookmark_count === 1 ? 'bookmark' : 'bookmarks' }}
                            </span>
                          </button>
                          <button
                            v-if="filters.collection === 'personal'"
                            type="button"
                            class="secondary icon-button tree-share-button"
                            :class="{
                              shared: locationHasShareRule(location),
                            }"
                            :aria-pressed="locationHasShareRule(location)"
                            :aria-label="
                              `Share personal bookmarks at ${
                                formatLocation(location.location_key)
                              }`
                            "
                            :disabled="loadingBookmarkShareRules"
                            :title="
                              locationHasShareRule(location)
                                ? 'Manage location sharing'
                                : 'Share location'
                            "
                            @click="shareLocation(location)"
                          >
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                              <circle cx="18" cy="5" r="3"></circle>
                              <circle cx="6" cy="12" r="3"></circle>
                              <circle cx="18" cy="19" r="3"></circle>
                              <path d="m8.7 10.7 6.6-4M8.7 13.3l6.6 4"></path>
                            </svg>
                          </button>
                        </div>

                        <div v-if="openLocation === location" class="deposits">
                          <p v-if="loadingBookmarks" class="muted">Loading deposits...</p>
                          <p v-else-if="bookmarks.length === 0" class="muted">
                            No deposits match the selected filters.
                          </p>
                          <template v-else>
                            <div class="table-wrap">
                              <table>
                                <thead>
                                  <tr>
                                    <th>Material</th>
                                    <th>Density</th>
                                    <th>Amount</th>
                                    <th>Rigs</th>
                                    <th>Commander</th>
                                    <th>Source</th>
                                    <th>Received</th>
                                    <th></th>
                                  </tr>
                                </thead>
                                <tbody>
                                  <tr v-for="bookmark in bookmarks" :key="bookmark.id">
                                    <td>{{ bookmark.material || 'Unknown' }}</td>
                                    <td>{{ bookmark.density || 'Unknown' }}</td>
                                    <td>{{ bookmark.amount || 'Unknown' }}</td>
                                    <td>{{ bookmark.rigs ?? 'Unknown' }}</td>
                                    <td>{{ bookmark.commander }}</td>
                                    <td>
                                      {{
                                        bookmark.deposit_type === 'crash'
                                          ? `Crash ${bookmark.crash_id}`
                                          : 'Personal'
                                      }}
                                    </td>
                                    <td>{{ formatDate(bookmark.received_at) }}</td>
                                    <td>
                                      <button
                                        v-if="
                                          filters.collection === 'personal'
                                          && bookmark.deposit_type === 'source'
                                        "
                                        type="button"
                                        class="secondary icon-button"
                                        :class="{
                                          shared: bookmarkHasShareRule(
                                            bookmarkShareScope(bookmark),
                                          ),
                                        }"
                                        :aria-pressed="
                                          bookmarkHasShareRule(
                                            bookmarkShareScope(bookmark),
                                          )
                                        "
                                        :aria-label="
                                          `Share ${bookmark.material || 'bookmark'}`
                                        "
                                        :disabled="loadingBookmarkShareRules"
                                        :title="
                                          bookmarkHasShareRule(
                                            bookmarkShareScope(bookmark),
                                          )
                                            ? 'Manage bookmark sharing'
                                            : 'Share bookmark'
                                        "
                                        @click="shareBookmark(bookmark)"
                                      >
                                        <svg viewBox="0 0 24 24" aria-hidden="true">
                                          <circle cx="18" cy="5" r="3"></circle>
                                          <circle cx="6" cy="12" r="3"></circle>
                                          <circle cx="18" cy="19" r="3"></circle>
                                          <path d="m8.7 10.7 6.6-4M8.7 13.3l6.6 4"></path>
                                        </svg>
                                      </button>
                                      <button
                                        v-if="bookmark.deposit_type === 'source'"
                                        type="button"
                                        class="remove icon-button"
                                        :aria-label="
                                          removingId === bookmark.id
                                            ? `Removing ${
                                                bookmark.material || 'bookmark'
                                              }`
                                            : `Remove ${
                                                bookmark.material || 'bookmark'
                                              }`
                                        "
                                        title="Remove bookmark"
                                        :disabled="removingId !== null"
                                        @click="removeBookmark(bookmark)"
                                      >
                                        <svg viewBox="0 0 24 24" aria-hidden="true">
                                          <path d="M4 7h16M9 7V4h6v3m-8 0 1 13h8l1-13M10 11v5m4-5v5"></path>
                                        </svg>
                                      </button>
                                    </td>
                                  </tr>
                                </tbody>
                              </table>
                            </div>
                          </template>
                        </div>
                      </article>

                    </template>
                  </div>
                </article>

              </template>
            </div>
          </article>
        </div>

        <nav class="pagination" aria-label="System pages">
          <button
            type="button"
            class="secondary"
            :disabled="systemPage === 0 || loadingSystems"
            aria-label="Previous page"
            @click="previousSystemPage"
          >
            ‹
          </button>
          <span>{{ pageLabel(systemPage, systemTotalCount) }}</span>
          <button
            type="button"
            class="secondary"
            :disabled="systemNextCursor === null || loadingSystems"
            aria-label="Next page"
            @click="nextSystemPage"
          >
            ›
          </button>
        </nav>
      </section>
      </template>
      </div>
    </section>
  </main>
</template>
