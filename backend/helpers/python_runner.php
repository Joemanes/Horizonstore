<?php
/**
 * HorizonStore — Python Runner
 * Jwenn yon egzekitab Python ki fonksyone sou sèvè a (menm si "python"
 * pa nan PATH Apache a — sa ki fèt souvan sou XAMPP/Windows), epi
 * egzekite yon script Python avèk li.
 *
 * Si Apache pa jwenn 'python'/'python3' menm lè yo enstale, se paske
 * sèvis/pwosesis Apache a pa erite PATH itilizatè Windows la. Fonksyon
 * sa a chèche egzekitab la dirèkteman nan kèk kote li abitye enstale.
 */

if (!function_exists('hs_find_python_binary')) {
    function hs_find_python_binary(): ?string {
        static $cached = null;
        static $checked = false;
        if ($checked) return $cached;
        $checked = true;

        // 0) Si w konfigire yon chemen manyèlman, sèvi ak li an premye.
        //    (Ex: define('HS_PYTHON_PATH', 'C:\\Python312\\python.exe'); nan config.php)
        if (defined('HS_PYTHON_PATH') && is_file(HS_PYTHON_PATH)) {
            $cached = HS_PYTHON_PATH;
            return $cached;
        }
        $envPath = getenv('HS_PYTHON_PATH');
        if ($envPath && is_file($envPath)) {
            $cached = $envPath;
            return $cached;
        }

        // 0b) Venv HorizonStore dedye (kreye pandan konfigirasyon sèvè a) —
        //     se la python-docx ak openpyxl reyèlman enstale.
        $venvCandidates = [
            'C:/horizonstore_venv/Scripts/python.exe',
            'C:\\horizonstore_venv\\Scripts\\python.exe',
        ];
        foreach ($venvCandidates as $venvPy) {
            if (is_file($venvPy)) {
                $cached = $venvPy;
                return $cached;
            }
        }

        // 1) Tante non senp yo (mache si PATH korèk)
        foreach (['python3', 'python', 'py'] as $cmd) {
            $probe = @shell_exec("$cmd --version 2>&1");
            if ($probe !== null && stripos($probe, 'Python') !== false) {
                $cached = $cmd;
                return $cached;
            }
        }

        // 2) Chèche egzekitab la dirèkteman nan kote li abitye ye sou Windows
        $patterns = [
            'C:/Python*/python.exe',
            'C:/Program Files/Python*/python.exe',
            'C:/Program Files (x86)/Python*/python.exe',
            'C:/Users/*/AppData/Local/Programs/Python/Python*/python.exe',
            'C:/ProgramData/Anaconda3/python.exe',
            'C:/Users/*/Anaconda3/python.exe',
            // Chemen tip Linux/macOS (si sèvè a se pa Windows)
            '/usr/bin/python3',
            '/usr/local/bin/python3',
            '/opt/homebrew/bin/python3',
        ];
        foreach ($patterns as $pattern) {
            $matches = glob($pattern);
            if ($matches) {
                // Pran vèsyon ki pi resan (dènye match aplabetik la, sa ki tipikman pi wo vèsyon)
                sort($matches);
                $candidate = end($matches);
                if (is_file($candidate)) {
                    $cached = $candidate;
                    return $cached;
                }
            }
        }

        $cached = null;
        return $cached;
    }
}

if (!function_exists('hs_run_python')) {
    /**
     * Egzekite yon script Python. Retounen ['ok'=>bool, 'output'=>string, 'binary'=>?string]
     */
    function hs_run_python(string $scriptPath, array $args): array {
        $bin = hs_find_python_binary();
        if ($bin === null) {
            return [
                'ok' => false,
                'output' => "Python pa jwenn sou sèvè a (ni nan PATH, ni nan kote li abitye enstale). Enstale Python (python.org) epi kontwole ke 'python --version' mache nan yon tèminal, oswa defini HS_PYTHON_PATH.",
                'binary' => null,
            ];
        }
        $quotedArgs = array_map(fn($a) => '"' . str_replace('"', '\\"', $a) . '"', $args);
        $cmd = '"' . $bin . '" "' . $scriptPath . '" ' . implode(' ', $quotedArgs) . ' 2>&1';
        $output = shell_exec($cmd);
        return [
            'ok' => true, // 'ok' isit la vle di nou te ka lanse Python, pa vle di script la reyisi
            'output' => (string)$output,
            'binary' => $bin,
        ];
    }
}
