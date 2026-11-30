{{-- Modelo 3D que muestra la app iOS (RealityKit no carga .glb). Los "escaneo:" y "receta:" vienen incluidos en la app. --}}
<label>Modelo 3D en la app iPhone<select x-model="{{ $modelo }}">
    <option value="">Sin modelo 3D</option>
    <optgroup label="Personalizables (quitar ingredientes)">
        <option value="receta:pizza">Pizza personalizable</option>
        <option value="receta:hamburguesa">Hamburguesa personalizable</option>
        <option value="receta:pollo">Pollo a la plancha personalizable</option>
    </optgroup>
    <optgroup label="Escaneos a escala real">
        <option value="escaneo:combo_pollo">Pollo a la brasa con papas</option>
        <option value="escaneo:combo_burger">Hamburguesa con papas</option>
        <option value="escaneo:burger_casera">Hamburguesa casera</option>
        <option value="escaneo:combo_bife">Bife con papas</option>
        <option value="escaneo:papas_fritas">Papas fritas</option>
        <option value="escaneo:pizza">Pizza</option>
        <option value="escaneo:pizza_3dst6">Pizza (variante 2)</option>
        <option value="escaneo:pizza_bigboss">Pizza grande</option>
        <option value="escaneo:salmon">Salmón</option>
        <option value="escaneo:gyoza">Gyozas</option>
        <option value="escaneo:momo">Momos</option>
        <option value="escaneo:torta_chocolate_fresas">Torta de chocolate con fresas</option>
        <option value="escaneo:torta_zanahoria">Torta de zanahoria</option>
        <option value="escaneo:tarta_limon">Tarta de limón</option>
        <option value="escaneo:tarta_frambuesa">Tarta de frambuesa</option>
        <option value="escaneo:pie_fresa">Pie con helado</option>
        <option value="escaneo:croissants">Croissants</option>
        <option value="escaneo:bowl_frutas">Bowl de frutas</option>
        <option value="escaneo:tabla_frutas">Tabla de frutas</option>
    </optgroup>
</select></label>
