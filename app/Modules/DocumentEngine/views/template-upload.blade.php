<label>Plik Word<input name="file" type="file" accept=".docx" required></label>
<details><summary>Definicja pól szablonu</summary><p>Definicja łączy znaczniki z formularzem treści. Nie określa stylów — te pozostają w pliku Word.</p>
<label>Pola (JSON)<textarea name="fields" rows="16" required spellcheck="false">{{ old('fields', json_encode($fields ?: [['name'=>'title','label'=>'Tytuł','type'=>'text','required'=>true]], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)) }}</textarea></label></details>
<label>Opis zmiany<textarea name="notes" rows="2" maxlength="2000">{{ old('notes') }}</textarea></label>
