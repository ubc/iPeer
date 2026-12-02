<?php
App::import('Lib', 'Toolkit');

/**
 * AppModel
 *
 * @uses Model
 * @package App
 * @author  Pan Luo <pan.luo@ubc.ca>
 */
class AppModel extends Model
{
    protected $errorMessage = array();

    /**
     * save override save function
     *
     * @param bool $data      data to be saved
     * @param bool $validate  is validated
     * @param bool $fieldList the list of fields
     *
     * @access public
     * @return array|bool
     */
    function save($data = null, $validate = true, $fieldList = array())
    {
        //clear modified field value before each save
        if (isset($this->data) && isset($this->data[$this->alias])) {
            unset($this->data[$this->alias]['modified']);
        }
        if (isset($data) && isset($data[$this->alias])) {
            unset($data[$this->alias]['modified']);
        }

        return parent::save($data, $validate, $fieldList);
    }


    /**
     * showErrors itterates through the errors array
     * and returns a concatinated string of errors sepearated by
     * the $sep
     *
     * @param string $sep A seperated defaults to <br />
     *
     * @return string
     * @access public
     */
    function showErrors($sep = "<br />")
    {
        $retval = "";
        foreach ($this->errorMessage as $key => $error) {
            if (!is_numeric($key)) {
                $error = $key.': '.$error;
            }
            $retval .= "$error $sep";
        }

        return $retval;
    }

    /**
     * getErrorMessage access method for $errorMessage
     *
     * @access public
     * @return string the error message
     */
    public function getErrorMessage()
    {
        return $this->errorMessage;
    }

    /**
     * The id of the one row the model works on ($this->id), or null when
     * $this->id is not one positive whole number: no id, or a list of ids
     * (delete() accepts a list). A cast such as (int) would turn a list into
     * 1 and no id into 0, and so point at other rows.
     *
     * In a delete, call it in beforeDelete() and keep the result for
     * afterDelete(): any find() on the model between them (core delete() runs
     * one for a model with belongsTo) makes a list of ids its first id.
     */
    protected function singleId(): ?int
    {
        $id = filter_var($this->id, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
        return $id === false ? null : $id;
    }
}

// EventTemplateType has the template type constants, used across the app.
// It extends AppModel, so it is loaded after the class above.
App::import('Model', 'EventTemplateType');
