export async function reducirFoto(archivo: File, ladoMax = 1600, calidad = 0.85): Promise<File> {
  const imagen = await createImageBitmap(archivo);
  const escala = Math.min(1, ladoMax / Math.max(imagen.width, imagen.height));
  const ancho = Math.round(imagen.width * escala);
  const alto = Math.round(imagen.height * escala);

  const canvas = document.createElement('canvas');
  canvas.width = ancho;
  canvas.height = alto;
  const ctx = canvas.getContext('2d');
  if (!ctx) {
    throw new Error('Canvas no disponible');
  }
  ctx.fillStyle = '#fff'; // PNG transparency would turn black in a JPEG
  ctx.fillRect(0, 0, ancho, alto);
  ctx.drawImage(imagen, 0, 0, ancho, alto);
  imagen.close();

  const blob = await new Promise<Blob | null>((resolver) =>
    canvas.toBlob(resolver, 'image/jpeg', calidad),
  );
  if (!blob) {
    throw new Error('No se ha podido procesar la foto');
  }

  const nombre = archivo.name.replace(/\.\w+$/, '') + '.jpg';
  return new File([blob], nombre, { type: 'image/jpeg' });
}