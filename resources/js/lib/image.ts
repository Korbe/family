const MAX_EDGE = 2560;

export const PHOTO_TYPES = 'image/jpeg,image/png,image/webp,image/gif';

export const VIDEO_TYPES = 'video/mp4,video/quicktime';

/**
 * Verkleinert Fotos vor dem Hochladen. Spart Datenvolumen und entfernt den Aufnahmeort
 * schon am Gerät. Der Server kodiert trotzdem noch einmal neu.
 */
export async function shrinkPhoto(file: File): Promise<File> {
    if (file.type === 'image/gif' || file.type.startsWith('video/')) {
        return file;
    }

    try {
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, MAX_EDGE / Math.max(bitmap.width, bitmap.height));

        if (scale === 1 && file.size < 1_500_000) {
            bitmap.close();
            return file;
        }

        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        canvas.getContext('2d')!.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close();

        const type = file.type === 'image/jpeg' ? 'image/jpeg' : 'image/webp';
        const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, type, 0.86));
        // Browser ohne WebP-Encoder liefern PNG, deshalb zählt der tatsächliche Typ.
        return blob ? new File([blob], 'foto', { type: blob.type }) : file;
    } catch {
        return file;
    }
}
