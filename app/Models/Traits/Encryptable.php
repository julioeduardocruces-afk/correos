<?php

declare(strict_types=1);

namespace App\Models\Traits;

use Illuminate\Support\Facades\Crypt;

/**
 * Trait Encryptable
 *
 * Proporciona encriptación automática de atributos sensibles.
 * Los atributos definidos en $encryptable se encriptan al guardar
 * y desencriptan al acceder.
 */
trait Encryptable
{
    /**
     * Get an attribute from the model.
     *
     * @param string $key
     * @return mixed
     */
    public function getAttribute($key)
    {
        $value = parent::getAttribute($key);

        if ($this->isEncryptable($key) && $value !== null && $value !== '') {
            try {
                return Crypt::decryptString($value);
            } catch (\Exception $e) {
                // Si falla la desencriptación, devolver el valor original
                // Esto puede pasar si el valor aún no está encriptado
                return $value;
            }
        }

        return $value;
    }

    /**
     * Set a given attribute on the model.
     *
     * @param string $key
     * @param mixed $value
     * @return mixed
     */
    public function setAttribute($key, $value)
    {
        if ($this->isEncryptable($key) && $value !== null && $value !== '') {
            $value = Crypt::encryptString($value);
        }

        return parent::setAttribute($key, $value);
    }

    /**
     * Verificar si un atributo debe ser encriptado
     *
     * @param string $key
     * @return bool
     */
    protected function isEncryptable(string $key): bool
    {
        return property_exists($this, 'encryptable') && in_array($key, $this->encryptable);
    }

    /**
     * Obtener el valor encriptado raw de un atributo
     *
     * @param string $key
     * @return mixed
     */
    public function getRawEncrypted(string $key)
    {
        return parent::getAttribute($key);
    }
}
