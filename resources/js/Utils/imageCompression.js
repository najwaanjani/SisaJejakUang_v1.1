export function formatBytesCompact(bytes) {
    const n = Number(bytes || 0);
    if (n < 1024) return `${n} B`;
    if (n < 1024 * 1024) return `${Math.round(n / 1024)} KB`;
    return `${(n / (1024 * 1024)).toFixed(1).replace('.', ',')} MB`;
}

function loadImageElement(src) {
    return new Promise((resolve, reject) => {
        const img = new Image();
        img.onload = () => resolve(img);
        img.onerror = () => reject(new Error('Gagal membaca gambar struk.'));
        img.src = src;
    });
}

function canvasToBlob(canvas, mime, quality) {
    return new Promise((resolve) => {
        canvas.toBlob((blob) => resolve(blob), mime, quality);
    });
}

/**
 * Mengompresi & mengubah ukuran foto struk secara proporsional via HTML5 Canvas.
 */
export async function compressReceiptImage(file, options = {}) {
    const maxDimension = options.maxDimension || 1280;
    const quality = options.quality || 0.78;
    const originalSize = file.size;

    if (
        !file ||
        !String(file.type || '').startsWith('image/') ||
        file.type === 'image/svg+xml' ||
        originalSize <= 150 * 1024
    ) {
        return { file, originalSize, finalSize: originalSize, compressed: false };
    }

    const objectUrl = URL.createObjectURL(file);
    try {
        const img = await loadImageElement(objectUrl);
        let width = img.naturalWidth || img.width;
        let height = img.naturalHeight || img.height;

        if (width > maxDimension || height > maxDimension) {
            if (width >= height) {
                height = Math.max(1, Math.round((height * maxDimension) / width));
                width = maxDimension;
            } else {
                width = Math.max(1, Math.round((width * maxDimension) / height));
                height = maxDimension;
            }
        }

        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const ctx = canvas.getContext('2d');
        if (!ctx) {
            return { file, originalSize, finalSize: originalSize, compressed: false };
        }
        ctx.drawImage(img, 0, 0, width, height);

        let blob = await canvasToBlob(canvas, 'image/webp', quality);
        let ext = 'webp';
        if (!blob || blob.type !== 'image/webp') {
            blob = await canvasToBlob(canvas, 'image/jpeg', quality);
            ext = 'jpg';
        }

        if (!blob || blob.size >= originalSize) {
            return { file, originalSize, finalSize: originalSize, compressed: false };
        }

        const baseName = String(file.name || 'receipt').replace(/\.[^/.]+$/, '');
        const compressedFile = new File([blob], `${baseName}.${ext}`, {
            type: blob.type,
            lastModified: Date.now(),
        });

        return {
            file: compressedFile,
            originalSize,
            finalSize: compressedFile.size,
            compressed: true,
        };
    } catch {
        return { file, originalSize, finalSize: originalSize, compressed: false };
    } finally {
        URL.revokeObjectURL(objectUrl);
    }
}
