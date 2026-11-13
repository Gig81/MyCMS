import { uploadForm, type Schemas } from '../shared/api';

export const MAX_SIDE = 2560;
export const MAX_PARALLEL = 2;

type Media = Schemas['MediaDetail'];

/**
 * Ridimensiona nel browser a lato lungo ≤ 2560 px (M2), applicando l'orientamento EXIF. Le immagini
 * già entro il limite e le GIF (animate) partono così come sono: la ricodifica la fa il server (M3).
 */
export async function resizeForUpload(file: File): Promise<Blob> {
  if (file.type === 'image/gif' || typeof createImageBitmap !== 'function') {
    return file;
  }
  let bitmap: ImageBitmap;
  try {
    bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
  } catch {
    return file; // formato non leggibile dal browser: decide il server
  }
  const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
  if (scale === 1) {
    bitmap.close();
    return file;
  }
  const canvas = document.createElement('canvas');
  canvas.width = Math.round(bitmap.width * scale);
  canvas.height = Math.round(bitmap.height * scale);
  canvas.getContext('2d')?.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
  bitmap.close();
  const type = file.type === 'image/png' || file.type === 'image/webp' ? file.type : 'image/jpeg';
  return new Promise((resolve) => {
    canvas.toBlob(
      (blob) => {
        resolve(blob ?? file);
      },
      type,
      0.9,
    );
  });
}

export async function uploadMedia(
  file: File,
  fields: { alt?: string; albumId?: number } = {},
): Promise<Media> {
  const blob = await resizeForUpload(file);
  const form = new FormData();
  form.append('file', blob, file.name);
  if (fields.alt !== undefined && fields.alt !== '') form.append('alt', fields.alt);
  if (fields.albumId !== undefined) form.append('album_id', String(fields.albumId));
  return uploadForm<Media>('/api/admin/media', form);
}

export interface QueueItem {
  id: number;
  name: string;
  status: 'in-attesa' | 'in-corso' | 'completato' | 'errore';
  error?: string;
  media?: Media;
}

/**
 * Coda di upload sequenziale con al massimo `parallel` invii contemporanei (M2). `onUpdate` riceve
 * lo stato di ogni file a ogni cambiamento.
 */
export async function runUploadQueue(
  files: File[],
  upload: (file: File) => Promise<Media>,
  onUpdate: (items: QueueItem[]) => void,
  parallel = MAX_PARALLEL,
): Promise<QueueItem[]> {
  const items: QueueItem[] = files.map((file, i) => ({
    id: i,
    name: file.name,
    status: 'in-attesa',
  }));
  const publish = () => {
    onUpdate(items.map((item) => ({ ...item })));
  };
  publish();
  let next = 0;
  const worker = async (): Promise<void> => {
    while (next < files.length) {
      const index = next++;
      const file = files[index];
      const item = items[index];
      if (file === undefined || item === undefined) return;
      item.status = 'in-corso';
      publish();
      try {
        item.media = await upload(file);
        item.status = 'completato';
      } catch (error) {
        item.status = 'errore';
        item.error = error instanceof Error ? error.message : 'Caricamento non riuscito';
        const details = (error as { problem?: { errors?: Record<string, string> } }).problem
          ?.errors;
        if (details !== undefined) item.error = Object.values(details).join(' ');
      }
      publish();
    }
  };
  await Promise.all(Array.from({ length: Math.min(parallel, files.length) }, () => worker()));
  return items;
}
