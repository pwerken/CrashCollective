<script setup lang="ts">
import { onMounted, ref } from 'vue';

type Bookmark = {
  id: number;
  deposit_type: string;
  system_name: string;
  body_name: string;
  location_key: number;
  material: string | null;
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
const error = ref('');

async function loadSynchronization(): Promise<void> {
  loading.value = true;
  error.value = '';

  try {
    const loaded: Bookmark[] = [];
    let cursor: string | null = null;
    do {
      const suffix = cursor === null
        ? ''
        : `?cursor=${encodeURIComponent(cursor)}`;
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

    bookmarks.value = loaded;
  } catch (cause) {
    error.value = cause instanceof Error
      ? cause.message
      : 'The synchronization list could not be loaded.';
  } finally {
    loading.value = false;
  }
}

function formatDate(value: string): string {
  return new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'medium',
  }).format(new Date(value));
}

onMounted(loadSynchronization);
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

      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <p v-else-if="loading" class="muted">Loading synchronized bookmarks...</p>
      <p v-else-if="bookmarks.length === 0" class="muted">
        Upload a bookmark from RhinoSpotter to see it here.
      </p>
      <div v-else class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>System</th>
              <th>Body</th>
              <th>Location</th>
              <th>Material</th>
              <th>Commander</th>
              <th>Received</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="bookmark in bookmarks" :key="bookmark.id">
              <td>{{ bookmark.system_name }}</td>
              <td>{{ bookmark.body_name }}</td>
              <td>{{ bookmark.location_key || 'Unassigned' }}</td>
              <td>{{ bookmark.material || 'Unknown' }}</td>
              <td>{{ bookmark.commander }}</td>
              <td>{{ formatDate(bookmark.received_at) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </main>
</template>
