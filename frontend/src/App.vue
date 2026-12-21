<script setup lang="ts">
import { onMounted, ref } from 'vue';

type Bookmark = {
  id: number;
  system: string;
  body: string;
  location: number;
  material: string | null;
  commander: string;
  received_at: string;
};

type SynchronizationResponse = {
  data: {
    bookmarks: Bookmark[];
    status: {
      bookmark_count: number;
      latest_upload_at: string | null;
      download_revision: number;
    };
  };
};

const bookmarks = ref<Bookmark[]>([]);
const status = ref<SynchronizationResponse['data']['status']>({
  bookmark_count: 0,
  latest_upload_at: null,
  download_revision: 0,
});
const loading = ref(true);
const error = ref('');

async function loadSynchronization(): Promise<void> {
  loading.value = true;
  error.value = '';

  try {
    const response = await fetch('/api/v1/bookmarks', {
      headers: { Accept: 'application/json' },
    });
    if (!response.ok) {
      throw new Error(`The server returned status ${response.status}.`);
    }

    const result = (await response.json()) as SynchronizationResponse;
    bookmarks.value = result.data.bookmarks;
    status.value = result.data.status;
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
          <strong>{{ status.bookmark_count }}</strong>
          synchronized
          {{ status.bookmark_count === 1 ? 'bookmark' : 'bookmarks' }}
        </p>
        <p>
          Download revision <strong>{{ status.download_revision }}</strong>
          <span v-if="status.latest_upload_at">
            - Latest upload {{ formatDate(status.latest_upload_at) }}
          </span>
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
              <td>{{ bookmark.system }}</td>
              <td>{{ bookmark.body }}</td>
              <td>{{ bookmark.location || 'Unassigned' }}</td>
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
