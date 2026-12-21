<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';

type Bookmark = {
  id: number;
  deposit_type: string;
  system_address: number | null;
  system_name: string;
  body_id: number | null;
  body_name: string;
  location_key: number;
  material: string | null;
  density: string | null;
  amount: string | null;
  rigs: number | null;
  commander: string;
  received_at: string;
};

type SynchronizationResponse = {
  data: Bookmark[];
  meta: {
    next_cursor: string | null;
  };
};

type ProblemResponse = {
  detail: string;
};

const bookmarks = ref<Bookmark[]>([]);
const loading = ref(true);
const removingId = ref<number | null>(null);
const error = ref('');
const systemOptions = ref<string[]>([]);
const availableCommodities = ref<Set<string>>(new Set());
const commodityOptions = [
  'Alexandrite',
  'Bastnasite',
  'Bromellite',
  'Copper',
  'Deuterium',
  'Diamond',
  'Gold',
  'Grandidierite',
  'Haematite',
  'Helium',
  'Helium-3',
  'Iridium',
  'Jadeite',
  'Lithium',
  'Low Temp Diamonds',
  'Magnesite',
  'Methanol Monohydrate Crystals',
  'Monazite',
  'Olivine',
  'Osmium',
  'Palladium',
  'Periclase Dunite',
  'Platinum',
  'Quartz Pyroxenite',
  'Rhodplumsite',
  'Ruby',
  'Samarium',
  'Sapphire',
  'Serendibite',
  'Silver',
  'Tantalum',
  'Thorium',
  'Thortveitite',
  'Titanium',
  'Tritium',
  'Uraninite',
  'Uranium',
  'Water',
] as const;
const filters = ref({
  system_name: '',
  commodity: '',
  density: '',
  amount: '',
  rigs: '',
});
let filterTimer: ReturnType<typeof setTimeout> | undefined;
let requestId = 0;

const bookmarkGroups = computed(() => {
  const groups = new Map<string, {
    key: string;
    system: string;
    body: string;
    location: number;
    bookmarks: Bookmark[];
  }>();

  for (const bookmark of bookmarks.value) {
    const key = [
      bookmark.system_address ?? bookmark.system_name,
      bookmark.body_id ?? bookmark.body_name,
      bookmark.location_key,
    ].join(':');
    const group = groups.get(key) ?? {
      key,
      system: bookmark.system_name,
      body: bookmark.body_name,
      location: bookmark.location_key,
      bookmarks: [],
    };
    group.bookmarks.push(bookmark);
    groups.set(key, group);
  }

  return [...groups.values()];
});

async function loadSynchronization(): Promise<void> {
  const currentRequest = ++requestId;
  loading.value = true;
  error.value = '';

  try {
    const loaded: Bookmark[] = [];
    let cursor: string | null = null;
    do {
      const query = new URLSearchParams();
      for (const [field, value] of Object.entries(filters.value)) {
        if (value !== '') {
          query.set(field, value);
        }
      }
      if (cursor !== null) {
        query.set('cursor', cursor);
      }
      const suffix = query.size === 0 ? '' : `?${query.toString()}`;
      const response = await fetch(`/api/v1/bookmarks${suffix}`, {
        headers: { Accept: 'application/json' },
      });
      if (!response.ok) {
        const problem = (await response.json().catch(() => null)) as ProblemResponse | null;
        throw new Error(
          problem?.detail ?? `The server returned status ${response.status}.`,
        );
      }

      const result = (await response.json()) as SynchronizationResponse;
      loaded.push(...result.data);
      cursor = result.meta.next_cursor;
    } while (cursor !== null);

    if (currentRequest !== requestId) {
      return;
    }

    bookmarks.value = loaded;
    if (Object.values(filters.value).every(value => value === '')) {
      systemOptions.value = [...new Set(loaded.map(bookmark => bookmark.system_name))]
        .sort((left, right) => left.localeCompare(right));
      availableCommodities.value = new Set(
        loaded
          .map(bookmark => bookmark.material)
          .filter((value): value is string => value !== null),
      );
    }
  } catch (cause) {
    if (currentRequest !== requestId) {
      return;
    }
    error.value = cause instanceof Error
      ? cause.message
      : 'The synchronization list could not be loaded.';
  } finally {
    if (currentRequest === requestId) {
      loading.value = false;
    }
  }
}

async function removeBookmark(bookmark: Bookmark): Promise<void> {
  if (!window.confirm(`Remove the ${bookmark.material ?? 'bookmark'} bookmark?`)) {
    return;
  }

  removingId.value = bookmark.id;
  error.value = '';
  try {
    const csrfToken = document
      .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
      ?.content;
    const response = await fetch(`/api/v1/bookmarks/${bookmark.id}`, {
      method: 'DELETE',
      headers: csrfToken === undefined ? undefined : {
        'X-CSRF-Token': csrfToken,
      },
    });
    if (!response.ok) {
      const problem = (await response.json().catch(() => null)) as ProblemResponse | null;
      throw new Error(
        problem?.detail ?? `The server returned status ${response.status}.`,
      );
    }

    await loadSynchronization();
  } catch (cause) {
    error.value = cause instanceof Error
      ? cause.message
      : 'The bookmark could not be removed.';
  } finally {
    removingId.value = null;
  }
}

function scheduleSynchronization(): void {
  clearTimeout(filterTimer);
  filterTimer = setTimeout(() => {
    void loadSynchronization();
  }, 250);
}

function formatDate(value: string): string {
  return new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'medium',
  }).format(new Date(value));
}

onMounted(loadSynchronization);
watch(filters, scheduleSynchronization, { deep: true });
onUnmounted(() => clearTimeout(filterTimer));
</script>

<template>
  <main class="shell">
    <section class="panel">
      <p class="eyebrow">Elite Dangerous RhinoSpotter bookmark synchronization</p>
      <h1>CrashCollective</h1>

      <div class="status">
        <p>
          <strong>{{ bookmarks.length }}</strong>
          synchronized
          {{ bookmarks.length === 1 ? 'bookmark' : 'bookmarks' }}
        </p>
        <button type="button" :disabled="loading" @click="loadSynchronization">
          {{ loading ? 'Loading...' : 'Reload' }}
        </button>
      </div>

      <form class="filters" @submit.prevent>
        <label>
          System
          <input
            v-model.trim="filters.system_name"
            type="text"
            list="system-options"
            maxlength="255"
          >
          <datalist id="system-options">
            <option v-for="system in systemOptions" :key="system" :value="system" />
          </datalist>
        </label>
        <label>
          Commodity
          <select v-model="filters.commodity">
            <option value=""></option>
            <option
              v-for="commodity in commodityOptions"
              :key="commodity"
              :value="commodity"
              :disabled="!availableCommodities.has(commodity)"
            >
              {{ commodity }}
            </option>
          </select>
        </label>
        <label>
          Density
          <select v-model="filters.density">
            <option value=""></option>
            <option value="High">High</option>
            <option value="Medium">Medium</option>
            <option value="Low">Low</option>
          </select>
        </label>
        <label>
          Amount
          <select v-model="filters.amount">
            <option value=""></option>
            <option value="High">High</option>
            <option value="Medium">Medium</option>
            <option value="Low">Low</option>
            <option value="Depleted">Depleted</option>
          </select>
        </label>
        <label>
          Rigs
          <select v-model="filters.rigs">
            <option value=""></option>
            <option v-for="rigs in 6" :key="rigs" :value="String(rigs)">
              {{ rigs }} or more
            </option>
          </select>
        </label>
      </form>

      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <p v-else-if="loading" class="muted">Loading synchronized bookmarks...</p>
      <p v-else-if="bookmarks.length === 0" class="muted">
        No synchronized bookmarks match the selected filters.
      </p>
      <div v-else class="bookmark-groups">
        <section v-for="group in bookmarkGroups" :key="group.key" class="bookmark-group">
          <h2>
            {{ group.system }} / {{ group.body }} /
            {{ group.location ? `Location ${group.location}` : 'Unassigned' }}
          </h2>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Material</th>
                  <th>Density</th>
                  <th>Amount</th>
                  <th>Rigs</th>
                  <th>Commander</th>
                  <th>Received</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="bookmark in group.bookmarks" :key="bookmark.id">
                  <td>{{ bookmark.material || 'Unknown' }}</td>
                  <td>{{ bookmark.density || 'Unknown' }}</td>
                  <td>{{ bookmark.amount || 'Unknown' }}</td>
                  <td>{{ bookmark.rigs ?? 'Unknown' }}</td>
                  <td>{{ bookmark.commander }}</td>
                  <td>{{ formatDate(bookmark.received_at) }}</td>
                  <td>
                    <button
                      type="button"
                      class="remove"
                      :disabled="removingId !== null"
                      @click="removeBookmark(bookmark)"
                    >
                      {{ removingId === bookmark.id ? 'Removing...' : 'Remove' }}
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
      </div>
    </section>
  </main>
</template>
